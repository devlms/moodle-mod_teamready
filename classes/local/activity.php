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

use cm_info;
use context_module;
use core\lock\lock;
use core\lock\lock_config;
use moodle_exception;
use stdClass;

/**
 * One activity: its settings, its phase, and the rules for moving between phases.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class activity {
    /** @var int Not started. The teacher picks questions and teams. */
    public const SETUP = 0;
    /** @var int Each student answers alone. */
    public const INDIVIDUAL = 1;
    /** @var int Teams scratch their card. */
    public const TEAM = 2;
    /** @var int Teams may argue against a question. */
    public const APPEALS = 3;
    /** @var int Finished, grades are in the gradebook. */
    public const CLOSED = 4;

    /** @var string[] Phase number to its short name, used in strings and settings. */
    public const NAMES = [
        self::SETUP => 'setup',
        self::INDIVIDUAL => 'individual',
        self::TEAM => 'team',
        self::APPEALS => 'appeals',
        self::CLOSED => 'closed',
    ];

    /** @var stdClass The teamready record. */
    public stdClass $record;
    /** @var cm_info */
    public cm_info $cm;
    /** @var stdClass The course. */
    public stdClass $course;
    /** @var context_module */
    public context_module $context;
    /** @var \question_usage_by_activity|null The usage once it was read. */
    public ?\question_usage_by_activity $usage = null;

    /**
     * Loads an activity.
     *
     * @param cm_info $cm
     * @param stdClass $course
     */
    private function __construct(cm_info $cm, stdClass $course) {
        $this->cm = $cm;
        $this->course = $course;
        $this->context = context_module::instance($cm->id);
        $this->reload();
    }

    /**
     * Loads by course module id.
     *
     * @param int $cmid
     * @return self
     */
    public static function from_cmid(int $cmid): self {
        [$course, $cm] = get_course_and_cm_from_cmid($cmid, 'teamready');
        return new self($cm, $course);
    }

    /**
     * Loads by instance id.
     *
     * @param int $id
     * @return self
     */
    public static function from_instance(int $id): self {
        [$course, $cm] = get_course_and_cm_from_instance($id, 'teamready');
        return new self($cm, $course);
    }

    /**
     * Reads the record again.
     */
    public function reload(): void {
        global $DB;
        $this->record = $DB->get_record('teamready', ['id' => $this->cm->instance], '*', MUST_EXIST);
    }

    /**
     * The current phase.
     *
     * @return int
     */
    public function phase(): int {
        return (int) $this->record->phase;
    }

    /**
     * The points table of the team test.
     *
     * @return scoring
     */
    public function scoring(): scoring {
        return new scoring($this->record->pointspertry);
    }

    /**
     * Takes a lock or gives up with a message a person understands.
     *
     * @param string $key
     * @return lock
     */
    public static function lock(string $key): lock {
        $lock = lock_config::get_lock_factory('mod_teamready')->get_lock($key, 10);
        if (!$lock) {
            throw new moodle_exception('error:busy', 'mod_teamready');
        }
        return $lock;
    }

    /**
     * The phase the dates ask for, never an earlier one than now.
     *
     * @param stdClass $record
     * @param int $now
     * @return int
     */
    public static function due_phase(stdClass $record, int $now): int {
        $due = (int) $record->phase;
        for ($phase = $due + 1; $phase <= self::CLOSED; $phase++) {
            $date = (int) $record->{'time' . self::NAMES[$phase]};
            if ($date && $date <= $now) {
                $due = $phase;
            }
        }
        return $due;
    }

    /**
     * Opens the phase whose date has passed. Safe to call on every page.
     */
    public function sync(): void {
        $due = self::due_phase($this->record, time());
        if ($due > $this->phase() && questions::count($this) > 0) {
            $this->move($due, false);
        }
    }

    /**
     * A teacher moves the activity to a phase.
     *
     * @param int $to
     */
    public function set_phase(int $to): void {
        $this->move($to, true);
    }

    /**
     * Whether the activity can go to a phase, and if not, why.
     *
     * @param int $to
     * @return string|null String key of the reason, null when it can.
     */
    public function blocked(int $to): ?string {
        global $DB;
        if (!isset(self::NAMES[$to])) {
            return 'error:phase';
        }
        if ($to > self::SETUP && !questions::count($this)) {
            return 'error:noquestions';
        }
        if ($to < $this->phase()) {
            // From the appeals on, everyone can see the right answers.
            if ($to <= self::TEAM && $this->phase() >= self::APPEALS) {
                return 'error:answersshown';
            }
            if ($to < self::TEAM && $this->has_scratches()) {
                return 'error:scratched';
            }
            if ($to == self::SETUP && $DB->record_exists('teamready_attempts', ['teamreadyid' => $this->record->id])) {
                return 'error:attempted';
            }
        }
        return null;
    }

    /**
     * Whether any team has scratched.
     *
     * @return bool
     */
    public function has_scratches(): bool {
        global $DB;
        return $DB->record_exists_sql(
            'SELECT 1 FROM {teamready_scratches} s JOIN {teamready_teams} t ON t.id = s.teamid WHERE t.teamreadyid = ?',
            [$this->record->id]
        );
    }

    /**
     * Moves to a phase and does what the step needs.
     *
     * @param int $to
     * @param bool $byhand Dates that would undo a manual choice are cleared.
     */
    private function move(int $to, bool $byhand): void {
        global $DB;
        $lock = self::lock('phase_' . $this->record->id);
        try {
            $this->reload();
            $from = $this->phase();
            if ($to == $from || (!$byhand && $to < $from)) {
                return;
            }
            if ($reason = $this->blocked($to)) {
                throw new moodle_exception($reason, 'mod_teamready');
            }
            $update = ['id' => $this->record->id, 'phase' => $to, 'timemodified' => time()];
            if ($byhand) {
                for ($phase = $to + 1; $phase <= self::CLOSED; $phase++) {
                    $field = 'time' . self::NAMES[$phase];
                    if ($this->record->$field && $this->record->$field <= time()) {
                        $update[$field] = 0;
                    }
                }
            }
            if (!$this->record->qubaid) {
                $update['qubaid'] = questions::start_usage($this);
            } else if ($to == self::SETUP) {
                questions::drop_usage($this);
                $update['qubaid'] = null;
            }
            // The phase changes first, so that nobody can answer while open tests are handed in.
            $DB->update_record('teamready', $update);
            $this->reload();
            if ($from < self::TEAM && $to >= self::TEAM) {
                individual::finish_open($this);
                teams::form($this);
            } else if ($to < self::TEAM && $from >= self::TEAM) {
                individual::reopen($this);
                teams::dissolve($this);
            }
            if ($to == self::CLOSED) {
                results::release($this);
            }
        } finally {
            $lock->release();
        }
        \mod_teamready\event\phase_changed::create([
            'objectid' => $this->record->id,
            'context' => $this->context,
            'other' => ['from' => $from, 'to' => $to],
        ])->trigger();
    }

    /**
     * The teams a teacher may see. In separate groups a teacher without access to all groups sees only their own.
     *
     * @param int $userid
     * @return int[]|null Group ids, or null for every team.
     */
    public function visible_groups(int $userid): ?array {
        if (
            groups_get_activity_groupmode($this->cm, $this->course) != SEPARATEGROUPS
            || has_capability('moodle/site:accessallgroups', $this->context, $userid)
        ) {
            return null;
        }
        return array_map('intval', groups_get_user_groups($this->course->id, $userid)[0]);
    }

    /**
     * Makes sure a page or service is used in the right phase.
     *
     * @param int $phase
     */
    public function require_phase(int $phase): void {
        if ($this->phase() != $phase) {
            throw new moodle_exception('error:notnow', 'mod_teamready');
        }
    }
}
