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
 * The individual test: one attempt per student, no result shown until the team test is over.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class individual {
    /**
     * The attempt of a student.
     *
     * @param activity $activity
     * @param int $userid
     * @return stdClass|null
     */
    public static function get(activity $activity, int $userid): ?stdClass {
        global $DB;
        return $DB->get_record('teamready_attempts', ['teamreadyid' => $activity->record->id, 'userid' => $userid]) ?: null;
    }

    /**
     * Starts the test, or returns the attempt that is already there.
     *
     * @param activity $activity
     * @param int $userid
     * @return stdClass
     */
    public static function start(activity $activity, int $userid): stdClass {
        global $DB;
        $lock = activity::lock("individual_{$activity->record->id}_$userid");
        try {
            if ($attempt = self::get($activity, $userid)) {
                return $attempt;
            }
            $activity->reload();
            $activity->require_phase(activity::INDIVIDUAL);
            $id = $DB->insert_record('teamready_attempts', [
                'teamreadyid' => $activity->record->id, 'userid' => $userid, 'timestart' => time(),
            ]);
        } finally {
            $lock->release();
        }
        \mod_teamready\event\individual_started::create([
            'objectid' => $id, 'context' => $activity->context, 'relateduserid' => $userid,
        ])->trigger();
        return self::get($activity, $userid);
    }

    /**
     * Saves one answer.
     *
     * @param activity $activity
     * @param int $userid
     * @param int $slot
     * @param int $choice
     */
    public static function save(activity $activity, int $userid, int $slot, int $choice): void {
        global $DB;
        $right = questions::is_right($activity, $slot, $choice);
        $lock = activity::lock("individual_{$activity->record->id}_$userid");
        try {
            $attempt = self::require_open($activity, $userid);
            $row = ['attemptid' => $attempt->id, 'slot' => $slot];
            $id = $DB->get_field('teamready_responses', 'id', $row);
            $row += ['choice' => $choice, 'isright' => (int) $right];
            if ($id) {
                $DB->update_record('teamready_responses', ['id' => $id] + $row);
            } else {
                $DB->insert_record('teamready_responses', $row);
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Hands the test in.
     *
     * @param activity $activity
     * @param int $userid
     */
    public static function finish(activity $activity, int $userid): void {
        $lock = activity::lock("individual_{$activity->record->id}_$userid");
        try {
            $attempt = self::require_open($activity, $userid);
            self::close($attempt->id, false);
        } finally {
            $lock->release();
        }
        self::finished($activity, $attempt, false);
    }

    /**
     * The open attempt, or an error a student understands.
     *
     * @param activity $activity
     * @param int $userid
     * @return stdClass
     */
    private static function require_open(activity $activity, int $userid): stdClass {
        $activity->reload();
        $activity->require_phase(activity::INDIVIDUAL);
        $attempt = self::get($activity, $userid);
        if (!$attempt || $attempt->timefinish) {
            throw new moodle_exception($attempt ? 'error:handedin' : 'error:notstarted', 'mod_teamready');
        }
        return $attempt;
    }

    /**
     * Closes an attempt and counts the right answers.
     *
     * @param int $attemptid
     * @param bool $auto
     */
    private static function close(int $attemptid, bool $auto): void {
        global $DB;
        $DB->update_record('teamready_attempts', [
            'id' => $attemptid,
            'timefinish' => time(),
            'autofinished' => (int) $auto,
            'rightcount' => $DB->count_records('teamready_responses', ['attemptid' => $attemptid, 'isright' => 1]),
        ]);
    }

    /**
     * What follows a finished attempt: log and completion.
     *
     * @param activity $activity
     * @param stdClass $attempt
     * @param bool $auto
     */
    private static function finished(activity $activity, stdClass $attempt, bool $auto): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        \mod_teamready\event\individual_submitted::create([
            'objectid' => $attempt->id, 'context' => $activity->context, 'relateduserid' => $attempt->userid,
            'other' => ['auto' => (int) $auto],
        ])->trigger();
        $completion = new \completion_info($activity->course);
        if ($completion->is_enabled($activity->cm) && $activity->record->completionindividual) {
            $completion->update_state($activity->cm, COMPLETION_COMPLETE, $attempt->userid);
        }
    }

    /**
     * Hands in every test still open, with the answers saved so far. Called when the team test opens.
     *
     * @param activity $activity
     */
    public static function finish_open(activity $activity): void {
        global $DB;
        $open = $DB->get_records('teamready_attempts', ['teamreadyid' => $activity->record->id, 'timefinish' => 0]);
        foreach ($open as $attempt) {
            $lock = activity::lock("individual_{$activity->record->id}_{$attempt->userid}");
            try {
                if ($DB->get_field('teamready_attempts', 'timefinish', ['id' => $attempt->id])) {
                    continue;
                }
                self::close($attempt->id, true);
            } finally {
                $lock->release();
            }
            self::finished($activity, $attempt, true);
        }
    }

    /**
     * Gives back the tests that were handed in only because the team test opened. Called when a teacher goes back.
     *
     * @param activity $activity
     */
    public static function reopen(activity $activity): void {
        global $DB;
        $DB->execute(
            'UPDATE {teamready_attempts} SET timefinish = 0, autofinished = 0, rightcount = NULL
              WHERE teamreadyid = ? AND autofinished = 1',
            [$activity->record->id]
        );
    }

    /**
     * Own answers.
     *
     * @param int $attemptid
     * @return stdClass[] Slot to record with choice and isright.
     */
    public static function responses(int $attemptid): array {
        global $DB;
        return $DB->get_records('teamready_responses', ['attemptid' => $attemptid], 'slot', 'slot, choice, isright');
    }
}
