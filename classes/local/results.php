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

namespace mod_teamready\local;

use stdClass;

/**
 * Grades for the gradebook and numbers for the teacher.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class results {
    /** @var int Grade item of the individual test. */
    public const ITEM_INDIVIDUAL = 0;
    /** @var int Grade item of the team test. */
    public const ITEM_TEAM = 1;

    /**
     * Sends all grades for the first time, or again.
     *
     * @param activity $activity
     */
    public static function release(activity $activity): void {
        global $DB;
        $DB->set_field('teamready', 'timegraded', time(), ['id' => $activity->record->id]);
        $activity->reload();
        self::push($activity, null);
    }

    /**
     * Sends grades to the gradebook.
     *
     * @param activity $activity
     * @param int[]|null $userids Null is everyone.
     */
    public static function push(activity $activity, ?array $userids): void {
        global $CFG;
        require_once($CFG->dirroot . '/mod/teamready/lib.php');
        foreach ($userids ?? [0] as $userid) {
            teamready_update_grades($activity->record, $userid);
        }
    }

    /**
     * Grades of one item. A student without an individual test, or in a team that did nothing, has none.
     *
     * @param stdClass $record The teamready record.
     * @param int $item ITEM_INDIVIDUAL or ITEM_TEAM.
     * @param int $userid 0 is everyone.
     * @return stdClass[] By user id, with userid and rawgrade.
     */
    public static function grades(stdClass $record, int $item, int $userid = 0): array {
        global $DB;
        $activity = activity::from_instance($record->id);
        $count = questions::count($activity);
        $filter = ['teamreadyid' => $record->id] + ($userid ? ['userid' => $userid] : []);
        $grades = [];
        if ($item == self::ITEM_INDIVIDUAL) {
            foreach ($DB->get_records('teamready_attempts', $filter) as $attempt) {
                if ($attempt->timefinish && $count) {
                    $grades[$attempt->userid] = (object) [
                        'userid' => $attempt->userid,
                        'rawgrade' => round($attempt->rightcount / $count * $record->gradeindividual, 5),
                    ];
                }
            }
            return $grades;
        }
        $teamgrades = [];
        foreach ($DB->get_records('teamready_members', $filter) as $member) {
            $teamgrades[$member->teamid] ??= self::team_grade($activity, $member->teamid, $count);
            if ($teamgrades[$member->teamid] !== false) {
                $grades[$member->userid] = (object) [
                    'userid' => $member->userid, 'rawgrade' => $teamgrades[$member->teamid],
                ];
            }
        }
        return $grades;
    }

    /**
     * Grade of a team.
     *
     * @param activity $activity
     * @param int $teamid
     * @param int $count Number of questions.
     * @return float|false False when the team did nothing.
     */
    private static function team_grade(activity $activity, int $teamid, int $count): float|false {
        $points = card::points($activity, $teamid);
        if (!array_filter($points, fn($state) => $state['solved'] || $state['wrong'] || $state['accepted'])) {
            return false;
        }
        return $activity->scoring()->grade(
            array_sum(array_column($points, 'points')),
            $count,
            (float) $activity->record->gradeteam
        );
    }

    /**
     * Per question: how many were right alone, and how many teams at the first scratch.
     *
     * @param activity $activity
     * @param stdClass[] $teams From teams::all(), so that a teacher counts only what they may see.
     * @param bool $all Whether that is every team; then students without a team count too.
     * @return array[] Slot to ['alone', 'aloneof', 'first', 'firstof', 'appeals'].
     */
    public static function by_question(activity $activity, array $teams, bool $all): array {
        global $DB;
        $members = array_merge([], ...array_column($teams, 'members'));
        $rows = [];
        for ($slot = 1; $slot <= questions::count($activity); $slot++) {
            $rows[$slot] = ['alone' => 0, 'aloneof' => 0, 'first' => 0, 'firstof' => 0, 'appeals' => 0];
        }
        $attempts = array_filter(
            $DB->get_records('teamready_attempts', ['teamreadyid' => $activity->record->id]),
            fn($attempt) => $attempt->timefinish && ($all || in_array($attempt->userid, $members))
        );
        foreach ($rows as &$row) {
            $row['aloneof'] = count($attempts);
        }
        unset($row);
        if ($attempts) {
            [$in, $params] = $DB->get_in_or_equal(array_keys($attempts));
            $right = $DB->get_records_sql_menu(
                "SELECT slot, COUNT(1) FROM {teamready_responses} WHERE isright = 1 AND attemptid $in GROUP BY slot",
                $params
            );
            foreach ($right as $slot => $count) {
                $rows[$slot]['alone'] = (int) $count;
            }
        }
        foreach ($teams as $team) {
            foreach (card::scratches($team->id) as $slot => $scratches) {
                $rows[$slot]['firstof']++;
                $rows[$slot]['first'] += (int) $scratches[0]->isright;
            }
        }
        foreach (appeals::of_teams(array_keys($teams)) as $appeal) {
            $rows[$appeal->slot]['appeals']++;
        }
        return $rows;
    }

    /**
     * Progress per team for the teacher's page. Before the team test opens, teams are the groups as they are now.
     *
     * @param activity $activity
     * @param int[]|null $groups Visible groups; null is every group.
     * @return array[] ['name', 'groupid', 'members', 'started', 'finished', 'solved', 'points', 'teamid']
     */
    public static function progress(activity $activity, ?array $groups): array {
        global $DB;
        $attempts = $DB->get_records_menu(
            'teamready_attempts',
            ['teamreadyid' => $activity->record->id],
            '',
            'userid, timefinish'
        );
        if ($activity->phase() >= activity::TEAM) {
            $teams = teams::all($activity, $groups);
        } else {
            $teams = [];
            $students = teams::students($activity);
            foreach (teams::groups($activity) as $group) {
                if ($groups === null || in_array($group->id, $groups)) {
                    $teams[$group->id] = (object) ['id' => 0, 'groupid' => $group->id, 'name' => $group->name, 'members' => []];
                }
            }
            foreach (teams::live($activity) as $userid => $list) {
                if (isset($students[$userid]) && count($list) == 1 && isset($teams[$list[0]])) {
                    $teams[$list[0]]->members[] = (int) $userid;
                }
            }
        }
        $rows = [];
        foreach ($teams as $team) {
            $points = $team->id ? card::points($activity, $team->id) : [];
            $rows[] = [
                'teamid' => (int) $team->id,
                'groupid' => (int) $team->groupid,
                'name' => format_string($team->name, true, ['context' => $activity->context]),
                'members' => count($team->members),
                'started' => count(array_intersect_key($attempts, array_flip($team->members))),
                'finished' => count(array_filter(array_intersect_key($attempts, array_flip($team->members)))),
                'solved' => count(array_filter($points, fn($state) => $state['solved'])),
                'points' => scoring::display(array_sum(array_column($points, 'points'))),
            ];
        }
        return $rows;
    }
}
