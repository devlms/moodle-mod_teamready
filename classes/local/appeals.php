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
 * Appeals: a team argues in writing that a question was wrong or unclear.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class appeals {
    /** @var int Nobody decided yet. */
    public const WAITING = 0;
    /** @var int The team gets full points. */
    public const ACCEPTED = 1;
    /** @var int Points stay as they are. */
    public const REFUSED = 2;
    /** @var int Longest text, in characters. */
    public const MAXLENGTH = 5000;

    /**
     * Appeals of one team.
     *
     * @param int $teamid
     * @return stdClass[] By slot.
     */
    public static function of_team(int $teamid): array {
        global $DB;
        return $DB->get_records('teamready_appeals', ['teamid' => $teamid], 'slot', 'slot, id, teamid, userid, reason, status,
            reply, decidedby, timecreated, timedecided');
    }

    /**
     * Appeals of several teams, waiting ones first.
     *
     * @param int[] $teamids
     * @return stdClass[]
     */
    public static function of_teams(array $teamids): array {
        global $DB;
        if (!$teamids) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($teamids);
        return $DB->get_records_select('teamready_appeals', "teamid $in", $params, 'status, slot, id');
    }

    /**
     * Sends an appeal, or changes one that nobody decided yet.
     *
     * @param activity $activity
     * @param stdClass $team
     * @param int $userid
     * @param int $slot
     * @param string $reason
     */
    public static function submit(activity $activity, stdClass $team, int $userid, int $slot, string $reason): void {
        global $DB;
        $reason = trim($reason);
        if ($reason === '' || \core_text::strlen($reason) > self::MAXLENGTH) {
            throw new moodle_exception('error:reason', 'mod_teamready', '', self::MAXLENGTH);
        }
        $lock = activity::lock("card_{$team->id}_$slot");
        try {
            $activity->reload();
            $activity->require_phase(activity::APPEALS);
            $points = card::points($activity, $team->id);
            if (!isset($points[$slot])) {
                throw new moodle_exception('error:question', 'mod_teamready');
            }
            $old = self::of_team($team->id)[$slot] ?? null;
            if ($old && $old->status != self::WAITING) {
                throw new moodle_exception('error:decided', 'mod_teamready');
            }
            if ($points[$slot]['points'] >= $activity->scoring()->full()) {
                throw new moodle_exception('error:fullpoints', 'mod_teamready');
            }
            $row = ['userid' => $userid, 'reason' => $reason, 'timecreated' => time()];
            if ($old) {
                $id = $old->id;
                $DB->update_record('teamready_appeals', ['id' => $id] + $row);
            } else {
                $id = $DB->insert_record('teamready_appeals', ['teamid' => $team->id, 'slot' => $slot] + $row);
            }
        } finally {
            $lock->release();
        }
        \mod_teamready\event\appeal_submitted::create([
            'objectid' => $id, 'context' => $activity->context, 'userid' => $userid,
            'other' => ['teamid' => (int) $team->id, 'slot' => $slot],
        ])->trigger();
    }

    /**
     * Accepts or refuses an appeal. A decision can be changed later.
     *
     * @param activity $activity
     * @param int $appealid
     * @param int $userid The teacher.
     * @param bool $accept
     * @param string $reply
     */
    public static function decide(activity $activity, int $appealid, int $userid, bool $accept, string $reply): void {
        global $DB;
        if (!in_array($activity->phase(), [activity::APPEALS, activity::CLOSED])) {
            throw new moodle_exception('error:notnow', 'mod_teamready');
        }
        $appeal = $DB->get_record('teamready_appeals', ['id' => $appealid], '*', MUST_EXIST);
        $team = teams::all($activity, $activity->visible_groups($userid))[$appeal->teamid] ?? null;
        if (!$team) {
            throw new moodle_exception('error:otherteam', 'mod_teamready');
        }
        $lock = activity::lock("card_{$team->id}_{$appeal->slot}");
        try {
            $DB->update_record('teamready_appeals', [
                'id' => $appeal->id,
                'status' => $accept ? self::ACCEPTED : self::REFUSED,
                'reply' => \core_text::substr(trim($reply), 0, self::MAXLENGTH),
                'decidedby' => $userid,
                'timedecided' => time(),
            ]);
        } finally {
            $lock->release();
        }
        $activity->reload();
        if ($activity->record->timegraded) {
            results::push($activity, $team->members);
        }
        \mod_teamready\event\appeal_decided::create([
            'objectid' => $appeal->id, 'context' => $activity->context, 'userid' => $userid,
            'other' => ['teamid' => (int) $team->id, 'slot' => (int) $appeal->slot, 'accepted' => (int) $accept],
        ])->trigger();
    }
}
