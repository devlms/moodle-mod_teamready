<?php
// This file is part of Moodle - https://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.
//
// Moodle is distributed in the hope that it will be useful,
// but WITHOUT ANY WARRANTY; without even the implied warranty of
// MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE.  See the
// GNU General Public License for more details.
//
// You should have received a copy of the GNU General Public License
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

namespace mod_teamready\output;

use mod_teamready\local\activity;
use mod_teamready\local\appeals;
use mod_teamready\local\card;
use mod_teamready\local\individual;
use mod_teamready\local\questions;
use mod_teamready\local\results;
use mod_teamready\local\scoring;
use mod_teamready\local\teams;
use moodle_url;
use stdClass;

/**
 * Data for the templates of each page.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class pages {
    /**
     * The four phases with the current one marked.
     *
     * @param activity $activity
     * @return array
     */
    public static function phases(activity $activity): array {
        $now = $activity->phase();
        $steps = [];
        foreach (activity::NAMES as $phase => $name) {
            if ($phase == activity::SETUP) {
                continue;
            }
            $date = (int) $activity->record->{"time$name"};
            $steps[] = [
                'name' => get_string("phase:$name", 'mod_teamready'),
                'now' => $phase == $now,
                'done' => $phase < $now,
                'state' => get_string('state:' . ($phase == $now ? 'now' : ($phase < $now ? 'done' : 'next')), 'mod_teamready'),
                'date' => $phase > $now && $date ? userdate($date, get_string('strftimedatetimeshort', 'langconfig')) : '',
            ];
        }
        return ['steps' => $steps];
    }

    /**
     * What every form on a page needs.
     *
     * @param activity $activity
     * @param string $page
     * @return array
     */
    private static function base(activity $activity, string $page = 'view'): array {
        return [
            'cmid' => (int) $activity->cm->id,
            'sesskey' => sesskey(),
            'action' => (new moodle_url("/mod/teamready/$page.php"))->out(false),
        ];
    }

    /**
     * The student's page.
     *
     * @param activity $activity
     * @param int $userid
     * @return array
     */
    public static function student(activity $activity, int $userid): array {
        $phase = $activity->phase();
        $out = self::base($activity) + [
            'phases' => self::phases($activity),
            'phase' => $phase,
            'isindividual' => $phase == activity::INDIVIDUAL,
            'isteam' => $phase == activity::TEAM,
            'questioncount' => questions::count($activity),
        ];
        if ($phase == activity::SETUP) {
            return $out + ['notice' => get_string('student:notstarted', 'mod_teamready')];
        }
        $attempt = individual::get($activity, $userid);
        if ($phase == activity::INDIVIDUAL) {
            if (!$attempt) {
                return $out + ['canstart' => true];
            }
            if ($attempt->timefinish) {
                return $out + ['notice' => get_string(
                    'student:handedin',
                    'mod_teamready',
                    userdate($attempt->timefinish, get_string('strftimetime', 'langconfig'))
                )];
            }
            return $out + ['test' => self::test($activity, $attempt)];
        }
        $team = teams::own($activity, $userid);
        if ($phase > activity::TEAM) {
            $out['alone'] = $attempt ? get_string('student:alone', 'mod_teamready', [
                'right' => (int) $attempt->rightcount, 'count' => $out['questioncount'],
            ]) : get_string('student:aloneno', 'mod_teamready');
        }
        if (is_string($team)) {
            return $out + ['problem' => get_string("team:$team", 'mod_teamready')];
        }
        $out['card'] = card::export($activity, $team, $userid);
        $out['members'] = self::member_names($activity, $team->id);
        if ($phase > activity::TEAM) {
            $sent = appeals::of_team($team->id);
            foreach ($out['card']['questions'] as &$question) {
                $appeal = $sent[$question['slot']] ?? null;
                $question['appeal'] = self::student_appeal($activity, $question, $appeal) + self::base($activity);
            }
        }
        return $out;
    }

    /**
     * Questions of the running individual test with the own answers.
     *
     * @param activity $activity
     * @param stdClass $attempt
     * @return array
     */
    public static function test(activity $activity, stdClass $attempt): array {
        $responses = individual::responses($attempt->id);
        $questions = array_values(questions::display($activity));
        foreach ($questions as &$question) {
            foreach ($question['options'] as &$option) {
                $option['slot'] = $question['slot'];
                $option['chosen'] = isset($responses[$question['slot']])
                    && $responses[$question['slot']]->choice == $option['choice'];
            }
        }
        return ['questions' => $questions, 'answered' => count($responses), 'count' => count($questions)];
    }

    /**
     * Names of a team, own team only.
     *
     * @param activity $activity
     * @param int $teamid
     * @return string
     */
    private static function member_names(activity $activity, int $teamid): string {
        global $DB;
        $users = $DB->get_records_sql(
            'SELECT u.* FROM {user} u JOIN {teamready_members} m ON m.userid = u.id
              WHERE m.teamid = ? AND u.deleted = 0 ORDER BY u.lastname, u.firstname',
            [$teamid]
        );
        $full = has_capability('moodle/site:viewfullnames', $activity->context);
        return implode(get_string('listsep', 'mod_teamready') . ' ', array_map(fn($user) => fullname($user, $full), $users));
    }

    /**
     * The appeal part under a question.
     *
     * @param activity $activity
     * @param array $question
     * @param stdClass|null $appeal
     * @return array
     */
    private static function student_appeal(activity $activity, array $question, ?stdClass $appeal): array {
        $open = $activity->phase() == activity::APPEALS
            && (!$appeal || $appeal->status == appeals::WAITING)
            && !($question['points'] === $question['full']);
        return [
            'slot' => $question['slot'],
            'canwrite' => $open,
            'reason' => $appeal->reason ?? '',
            'sent' => (bool) $appeal,
            'maxlength' => appeals::MAXLENGTH,
            'show' => $appeal && !$open,
            'waiting' => $appeal && $appeal->status == appeals::WAITING,
            'accepted' => $appeal && $appeal->status == appeals::ACCEPTED,
            'refused' => $appeal && $appeal->status == appeals::REFUSED,
            'reply' => $appeal->reply ?? '',
        ];
    }

    /**
     * Teams table and the sentence above it. Also sent to the waiting browser.
     *
     * @param activity $activity
     * @param int $userid
     * @return array
     */
    public static function progress(activity $activity, int $userid): array {
        $groups = $activity->visible_groups($userid);
        $rows = results::progress($activity, $groups);
        $count = questions::count($activity);
        $phase = $activity->phase();
        $members = array_sum(array_column($rows, 'members'));
        $full = scoring::display($activity->scoring()->full() * $count);
        foreach ($rows as &$row) {
            $row['points'] = get_string('outof', 'mod_teamready', ['a' => $row['points'], 'b' => $full]);
            $row['finished'] = get_string('outof', 'mod_teamready', ['a' => $row['finished'], 'b' => $row['members']]);
            $row['solvedpercent'] = $count ? round($row['solved'] / $count * 100) : 0;
            $row['solved'] = get_string('outof', 'mod_teamready', ['a' => $row['solved'], 'b' => $count]);
        }
        unset($row);
        $summary = get_string('summary:setup', 'mod_teamready');
        if ($phase == activity::INDIVIDUAL) {
            $done = 0;
            foreach (results::progress($activity, $groups) as $row) {
                $done += $row['finished'];
            }
            $summary = get_string('summary:individual', 'mod_teamready', ['a' => $done, 'b' => $members]);
        } else if ($phase == activity::TEAM) {
            $solved = 0;
            foreach (results::progress($activity, $groups) as $row) {
                $solved += $row['solved'];
            }
            $summary = get_string('summary:team', 'mod_teamready', ['a' => $solved, 'b' => $count * count($rows)]);
        } else if ($phase == activity::APPEALS) {
            $waiting = self::waiting($activity, $userid);
            $summary = get_string($waiting == 1 ? 'summary:appeal' : 'summary:appeals', 'mod_teamready', $waiting);
        } else if ($phase == activity::CLOSED) {
            $summary = get_string(
                'summary:closed',
                'mod_teamready',
                userdate($activity->record->timegraded, get_string('strftimedatetimeshort', 'langconfig'))
            );
        }
        return [
            'summary' => $summary,
            'hasteams' => (bool) $rows,
            'teams' => $rows,
            'showcard' => $phase >= activity::TEAM,
            'nogroup' => $groups === [],
        ];
    }

    /**
     * Appeals waiting for this teacher.
     *
     * @param activity $activity
     * @param int $userid
     * @return int
     */
    public static function waiting(activity $activity, int $userid): int {
        $teams = array_keys(teams::all($activity, $activity->visible_groups($userid)));
        return count(array_filter(appeals::of_teams($teams), fn($appeal) => $appeal->status == appeals::WAITING));
    }

    /**
     * The teacher's page.
     *
     * @param activity $activity
     * @param int $userid
     * @return array
     */
    public static function teacher(activity $activity, int $userid): array {
        $phase = $activity->phase();
        $manage = has_capability('mod/teamready:manage', $activity->context, $userid);
        $out = self::base($activity) + [
            'phases' => self::phases($activity),
            'phase' => $phase,
            'manage' => $manage,
            'advice' => get_string('advice:' . activity::NAMES[$phase], 'mod_teamready'),
            'progress' => self::progress($activity, $userid),
        ];
        if (!$manage) {
            return $out;
        }
        $link = fn($page) => (new moodle_url("/mod/teamready/$page.php", ['id' => $activity->cm->id]))->out(false);
        $count = questions::count($activity);
        $problems = teams::problems($activity);
        $warnings = [];
        if (!$count) {
            $warnings[] = ['text' => get_string('warn:noquestions', 'mod_teamready'), 'url' => $link('questions'),
                'link' => get_string('warn:addquestions', 'mod_teamready')];
        }
        if ($phase < activity::APPEALS) {
            foreach ($problems as $kind => $students) {
                if ($number = count($students)) {
                    $warnings[] = [
                        'text' => get_string($number == 1 ? "warn:{$kind}1" : "warn:$kind", 'mod_teamready', $number),
                        'url' => $link('teams'),
                        'link' => get_string('warn:teams', 'mod_teamready'),
                    ];
                }
            }
        }
        if ($phase >= activity::TEAM && ($moves = teams::moves($activity))) {
            $warnings[] = ['text' => get_string(count($moves) == 1 ? 'warn:moved1' : 'warn:moved', 'mod_teamready', count($moves)),
                'url' => $link('teams'), 'link' => get_string('warn:teams', 'mod_teamready')];
        }
        $out['warnings'] = $warnings;
        $out['haswarnings'] = (bool) $warnings;
        if ($phase < activity::CLOSED) {
            $out['next'] = [
                'to' => $phase + 1,
                'label' => get_string('open:' . activity::NAMES[$phase + 1], 'mod_teamready'),
                'blocked' => (bool) $activity->blocked($phase + 1),
            ];
        }
        if ($phase > activity::SETUP && !$activity->blocked($phase - 1)) {
            $out['back'] = ['to' => $phase - 1, 'label' => get_string('back:' . activity::NAMES[$phase - 1], 'mod_teamready')];
        }
        return $out;
    }

    /**
     * The questions page.
     *
     * @param activity $activity
     * @param int $categoryid Category to show, 0 is the first with questions.
     * @return array
     */
    public static function questions(activity $activity, int $categoryid): array {
        $picked = array_values(questions::picked($activity));
        $editable = $activity->phase() == activity::SETUP;
        $rows = [];
        foreach ($picked as $i => $row) {
            $rows[] = [
                'slot' => (int) $row->slot,
                'text' => questions::plain($row->questiontext, $row->questiontextformat),
                'name' => format_string($row->name),
                'first' => $i == 0,
                'last' => $i == count($picked) - 1,
                'newer' => $row->latest > $row->version,
                'editable' => $editable,
            ];
        }
        $out = self::base($activity, 'questions') + [
            'editable' => $editable, 'picked' => $rows, 'haspicked' => (bool) $rows,
            'bankurl' => (new moodle_url('/question/edit.php', ['cmid' => $activity->cm->id]))->out(false),
        ];
        if (!$editable) {
            return $out;
        }
        $categories = [];
        foreach (questions::available($activity) as $row) {
            $categories[$row->categoryid]['name'] ??= \context::instance_by_id($row->contextid)->get_context_name(false, true)
                . ': ' . format_string($row->categoryname);
            $categories[$row->categoryid]['questions'][] = [
                'id' => (int) $row->id, 'name' => format_string($row->name),
                'text' => questions::plain($row->questiontext, $row->questiontextformat),
            ];
        }
        if (!isset($categories[$categoryid])) {
            $categoryid = (int) array_key_first($categories);
        }
        $options = [];
        foreach ($categories as $id => $category) {
            $options[] = ['id' => $id, 'selected' => $id == $categoryid, 'name' => get_string(
                'questions:category',
                'mod_teamready',
                ['name' => $category['name'], 'count' => count($category['questions'])]
            )];
        }
        return $out + [
            'hasavailable' => (bool) $categories,
            'categories' => $options,
            'categoryid' => $categoryid,
            'available' => $categories[$categoryid]['questions'] ?? [],
        ];
    }

    /**
     * The teams page.
     *
     * @param activity $activity
     * @param \renderer_base $output
     * @return array
     */
    public static function teams(activity $activity, \renderer_base $output): array {
        $students = teams::students($activity);
        $fixed = $activity->phase() >= activity::TEAM;
        $person = fn($user) => [
            'picture' => $output->user_picture($user, ['size' => 24, 'link' => false, 'alttext' => false]),
            'name' => fullname($user, has_capability('moodle/site:viewfullnames', $activity->context)),
        ];
        $list = [];
        if ($fixed) {
            foreach (teams::all($activity) as $team) {
                $list[$team->id] = ['name' => $team->name, 'members' => $team->members];
            }
        } else {
            foreach (teams::groups($activity) as $group) {
                $list[$group->id] = ['name' => $group->name, 'members' => []];
            }
            foreach (teams::live($activity) as $userid => $groups) {
                if (count($groups) == 1) {
                    $list[$groups[0]]['members'][] = $userid;
                }
            }
        }
        $rows = [];
        foreach ($list as $team) {
            $members = array_values(array_map($person, array_intersect_key($students, array_flip($team['members']))));
            $rows[] = [
                'name' => format_string($team['name'], true, ['context' => $activity->context]),
                'members' => $members, 'count' => count($members), 'empty' => !$members,
            ];
        }
        $problems = teams::problems($activity);
        $none = array_values(array_map($person, $problems[teams::NONE]));
        $grouping = $activity->record->groupingid ? groups_get_grouping($activity->record->groupingid) : null;
        $moves = $fixed ? count(teams::moves($activity)) : 0;
        return self::base($activity, 'teams') + [
            'source' => $grouping
                ? get_string('teams:grouping', 'mod_teamready', format_string($grouping->name))
                : get_string('teams:allgroups', 'mod_teamready'),
            'fixed' => $fixed,
            'teams' => $rows, 'hasteams' => (bool) $rows,
            'none' => $none, 'hasnone' => (bool) $none, 'nonecount' => count($none),
            'suggested' => max(1, (int) round(count($none) / 6)),
            'canspread' => $none && $activity->phase() <= activity::TEAM
                && has_capability('moodle/course:managegroups', $activity->context),
            'several' => array_values(array_map($person, $problems[teams::SEVERAL])),
            'hasseveral' => (bool) $problems[teams::SEVERAL],
            'moves' => $moves, 'hasmoves' => $moves > 0,
            'groupsurl' => (new moodle_url('/group/index.php', ['id' => $activity->course->id]))->out(false),
        ];
    }

    /**
     * The page where teachers decide appeals.
     *
     * @param activity $activity
     * @param int $userid
     * @return array
     */
    public static function appeals(activity $activity, int $userid): array {
        global $DB;
        $groups = $activity->visible_groups($userid);
        $teams = teams::all($activity, $groups);
        $display = $activity->record->qubaid ? questions::display($activity) : [];
        $rows = [];
        foreach (appeals::of_teams(array_keys($teams)) as $appeal) {
            $question = $display[$appeal->slot];
            $right = questions::right_choice($activity, $appeal->slot);
            $tries = [];
            foreach (card::scratches($appeal->teamid)[$appeal->slot] ?? [] as $i => $scratch) {
                $tries[$scratch->choice] = $i + 1;
            }
            foreach ($question['options'] as &$option) {
                $option['right'] = $option['choice'] === $right;
                $option['try'] = isset($tries[$option['choice']])
                    ? get_string('appeals:try', 'mod_teamready', $tries[$option['choice']]) : '';
            }
            unset($option);
            $author = $appeal->userid ? $DB->get_record('user', ['id' => $appeal->userid]) : null;
            $rows[] = $question + self::base($activity, 'appeals') + [
                'id' => (int) $appeal->id,
                'title' => get_string('appeals:title', 'mod_teamready', [
                    'team' => format_string($teams[$appeal->teamid]->name, true, ['context' => $activity->context]),
                    'slot' => (int) $appeal->slot,
                ]),
                'reason' => $appeal->reason,
                'by' => $author ? get_string('appeals:by', 'mod_teamready', [
                    'name' => fullname($author, has_capability('moodle/site:viewfullnames', $activity->context)),
                    'time' => userdate($appeal->timecreated, get_string('strftimedatetimeshort', 'langconfig')),
                ]) : '',
                'waiting' => $appeal->status == appeals::WAITING,
                'accepted' => $appeal->status == appeals::ACCEPTED,
                'refused' => $appeal->status == appeals::REFUSED,
                'reply' => $appeal->reply ?? '',
            ];
        }
        return [
            'appeals' => $rows, 'hasappeals' => (bool) $rows, 'nogroup' => $groups === [],
            'full' => scoring::display($activity->scoring()->full()),
            'later' => $activity->phase() < activity::APPEALS,
        ];
    }

    /**
     * The results page.
     *
     * @param activity $activity
     * @param int $userid
     * @param \renderer_base $output
     * @return array
     */
    public static function results(activity $activity, int $userid, \renderer_base $output): array {
        $groups = $activity->visible_groups($userid);
        $teams = teams::all($activity, $groups);
        $titles = questions::titles($activity);
        $share = fn($a, $b) => $b ? (int) round($a / $b * 100) : 0;
        $rows = [];
        foreach (results::by_question($activity, $teams, $groups === null) as $slot => $row) {
            $rows[] = [
                'slot' => $slot, 'text' => $titles[$slot] ?? '', 'appeals' => $row['appeals'],
                'hasalone' => $row['aloneof'] > 0, 'alone' => $share($row['alone'], $row['aloneof']),
                'alonetext' => get_string('outof', 'mod_teamready', ['a' => $row['alone'], 'b' => $row['aloneof']]),
                'hasfirst' => $row['firstof'] > 0, 'first' => $share($row['first'], $row['firstof']),
                'firsttext' => get_string('outof', 'mod_teamready', ['a' => $row['first'], 'b' => $row['firstof']]),
            ];
        }
        $count = questions::count($activity);
        $full = scoring::display($activity->scoring()->full() * $count);
        $teamof = [];
        $points = [];
        foreach ($teams as $team) {
            $points[$team->id] = scoring::display(array_sum(array_column(card::points($activity, $team->id), 'points')));
            $teamof += array_fill_keys($team->members, $team);
        }
        $people = [];
        foreach (teams::students($activity) as $id => $student) {
            $team = $teamof[$id] ?? null;
            if (!$team && $groups !== null) {
                continue;
            }
            $attempt = individual::get($activity, $id);
            $people[] = [
                'picture' => $output->user_picture($student, ['size' => 24, 'link' => false, 'alttext' => false]),
                'name' => fullname($student, has_capability('moodle/site:viewfullnames', $activity->context)),
                'team' => $team ? format_string($team->name, true, ['context' => $activity->context]) : '',
                'alone' => $attempt && $attempt->timefinish
                    ? get_string('outof', 'mod_teamready', ['a' => (int) $attempt->rightcount, 'b' => $count]) : '',
                'auto' => $attempt && $attempt->autofinished,
                'points' => $team ? get_string('outof', 'mod_teamready', ['a' => $points[$team->id], 'b' => $full]) : '',
            ];
        }
        return [
            'started' => $activity->phase() >= activity::TEAM, 'nogroup' => $groups === [],
            'questions' => $rows, 'people' => $people, 'haspeople' => (bool) $people,
            'grades' => $activity->record->timegraded ? get_string(
                'summary:closed',
                'mod_teamready',
                userdate($activity->record->timegraded, get_string('strftimedatetimeshort', 'langconfig'))
            ) : get_string('results:nogrades', 'mod_teamready'),
        ];
    }
}
