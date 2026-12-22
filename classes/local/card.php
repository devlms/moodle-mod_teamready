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

use moodle_exception;
use stdClass;

/**
 * The scratch card of a team.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class card {
    /**
     * What a team scratched, in order.
     *
     * @param int $teamid
     * @return array[] Slot to a list of scratch records.
     */
    public static function scratches(int $teamid): array {
        global $DB;
        $out = [];
        foreach ($DB->get_records('teamready_scratches', ['teamid' => $teamid], 'id') as $scratch) {
            $out[$scratch->slot][] = $scratch;
        }
        return $out;
    }

    /**
     * Scratches one option. One question of one team can be scratched by one person at a time.
     *
     * @param activity $activity
     * @param stdClass $team
     * @param int $userid
     * @param int $slot
     * @param int $choice
     * @param int $seen How many scratches the student saw on this question. When a team mate was faster, nothing is scratched.
     * @return bool True when scratched, false when the card had changed.
     */
    public static function scratch(activity $activity, stdClass $team, int $userid, int $slot, int $choice, int $seen): bool {
        global $DB;
        $right = questions::is_right($activity, $slot, $choice);
        $lock = activity::lock("card_{$team->id}_$slot");
        try {
            $activity->reload();
            $activity->require_phase(activity::TEAM);
            $before = $DB->get_records('teamready_scratches', ['teamid' => $team->id, 'slot' => $slot]);
            if (count($before) != $seen) {
                return false;
            }
            foreach ($before as $scratch) {
                if ($scratch->isright || $scratch->choice == $choice) {
                    throw new moodle_exception('error:scratchdone', 'mod_teamready');
                }
            }
            $id = $DB->insert_record('teamready_scratches', [
                'teamid' => $team->id, 'slot' => $slot, 'choice' => $choice,
                'isright' => (int) $right, 'userid' => $userid, 'timecreated' => time(),
            ]);
        } finally {
            $lock->release();
        }
        \mod_teamready\event\option_scratched::create([
            'objectid' => $id, 'context' => $activity->context, 'userid' => $userid,
            'other' => ['teamid' => (int) $team->id, 'slot' => $slot, 'right' => (int) $right, 'try' => $seen + 1],
        ])->trigger();
        return true;
    }

    /**
     * Points of a team per question.
     *
     * @param activity $activity
     * @param int $teamid
     * @return array[] Slot to ['wrong', 'solved', 'accepted', 'points'].
     */
    public static function points(activity $activity, int $teamid): array {
        $scoring = $activity->scoring();
        $scratches = self::scratches($teamid);
        $appeals = appeals::of_team($teamid);
        $out = [];
        for ($slot = 1; $slot <= questions::count($activity); $slot++) {
            $solved = false;
            $wrong = 0;
            foreach ($scratches[$slot] ?? [] as $scratch) {
                $scratch->isright ? $solved = true : $wrong++;
            }
            $accepted = isset($appeals[$slot]) && $appeals[$slot]->status == appeals::ACCEPTED;
            $out[$slot] = [
                'wrong' => $wrong, 'solved' => $solved, 'accepted' => $accepted,
                'points' => $scoring->earned($wrong, $solved, $accepted),
            ];
        }
        return $out;
    }

    /**
     * The card as a team member may see it. While the team test runs, the right option shows only once it is scratched.
     *
     * @param activity $activity
     * @param stdClass $team
     * @param int $userid
     * @return array Context of the template mod_teamready/card.
     */
    public static function export(activity $activity, stdClass $team, int $userid): array {
        $scoring = $activity->scoring();
        $scratches = self::scratches($team->id);
        $points = self::points($activity, $team->id);
        $over = $activity->phase() > activity::TEAM;
        $attempt = individual::get($activity, $userid);
        $own = $attempt ? individual::responses($attempt->id) : [];
        $names = self::names($activity, $scratches);
        $questions = [];
        foreach (questions::display($activity) as $slot => $question) {
            $state = $points[$slot];
            $closed = $over || $state['solved'];
            $right = $over ? questions::right_choice($activity, $slot) : null;
            $done = [];
            foreach ($scratches[$slot] ?? [] as $i => $scratch) {
                $done[$scratch->choice] = $scratch;
            }
            $next = scoring::display($scoring->next($state['wrong']));
            foreach ($question['options'] as &$option) {
                $scratch = $done[$option['choice']] ?? null;
                $isright = $scratch ? (bool) $scratch->isright : $right === $option['choice'];
                $option += [
                    'slot' => $slot,
                    'mine' => isset($own[$slot]) && $own[$slot]->choice == $option['choice'],
                    'scratched' => (bool) $scratch,
                    'right' => $isright,
                    'wrong' => $scratch && !$scratch->isright,
                    'by' => $scratch ? ($names[$scratch->userid] ?? '') : '',
                    'open' => !$scratch && !$closed,
                    'next' => $next,
                ];
            }
            unset($option);
            $questions[] = $question + [
                'tries' => count($done),
                'solved' => $state['solved'],
                'closed' => $closed,
                'accepted' => $state['accepted'],
                'points' => scoring::display($state['points']),
                'full' => scoring::display($scoring->full()),
                'next' => $next,
            ];
        }
        $total = array_sum(array_column($points, 'points'));
        return [
            'teamid' => (int) $team->id,
            'team' => format_string($team->name, true, ['context' => $activity->context]),
            'questions' => $questions,
            'solved' => count(array_filter($points, fn($state) => $state['solved'])),
            'count' => count($points),
            'points' => scoring::display($total),
            'full' => scoring::display($scoring->full() * count($points)),
            'over' => $over,
            'version' => self::version($activity, $team->id),
        ];
    }

    /**
     * A short mark that changes whenever the card does, so that waiting browsers need not load it again.
     *
     * @param activity $activity
     * @param int $teamid
     * @return string
     */
    public static function version(activity $activity, int $teamid): string {
        global $DB;
        return $activity->phase() . '-' . $teamid . '-' . $DB->count_records('teamready_scratches', ['teamid' => $teamid]);
    }

    /**
     * Full names of those who scratched.
     *
     * @param activity $activity
     * @param array[] $scratches
     * @return string[] By user id.
     */
    private static function names(activity $activity, array $scratches): array {
        global $DB;
        $ids = [];
        foreach ($scratches as $list) {
            foreach ($list as $scratch) {
                $ids[$scratch->userid] = $scratch->userid;
            }
        }
        $names = [];
        foreach ($ids ? $DB->get_records_list('user', 'id', $ids) : [] as $user) {
            $names[$user->id] = fullname($user, has_capability('moodle/site:viewfullnames', $activity->context));
        }
        return $names;
    }
}
