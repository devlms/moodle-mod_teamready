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

namespace mod_teamready;

use mod_teamready\local\activity;
use mod_teamready\local\card;
use mod_teamready\local\teams;
use stdClass;

/**
 * A class with two teams of two, one student without a group, one in both groups, and a teacher.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
trait fixture {
    /** @var stdClass Course. */
    protected stdClass $course;
    /** @var stdClass Instance with cmid. */
    protected stdClass $instance;
    /** @var activity */
    protected activity $activity;
    /** @var stdClass[] People: ana and ben (team 1), cem and dua (team 2), eli (no group), fay (both groups), teacher, helper. */
    protected array $people = [];
    /** @var stdClass[] Groups 1 and 2. */
    protected array $groups = [];

    /**
     * Question generators need the question library.
     */
    public static function setUpBeforeClass(): void {
        global $CFG;
        parent::setUpBeforeClass();
        require_once($CFG->libdir . '/questionlib.php');
        require_once($CFG->dirroot . '/mod/teamready/lib.php');
    }

    /**
     * Makes the class.
     *
     * @param array $settings Of the activity.
     * @param int $questions
     */
    protected function make(array $settings = [], int $questions = 3): void {
        $this->resetAfterTest();
        $this->setAdminUser();
        $generator = $this->getDataGenerator();
        $this->course = $generator->create_course(['enablecompletion' => 1]);
        foreach (['ana', 'ben', 'cem', 'dua', 'eli', 'fay'] as $name) {
            $this->people[$name] = $generator->create_and_enrol($this->course, 'student', [
                'username' => $name, 'firstname' => ucfirst($name), 'lastname' => 'Student',
            ]);
        }
        $this->people['teacher'] = $generator->create_and_enrol($this->course, 'editingteacher');
        $this->people['helper'] = $generator->create_and_enrol($this->course, 'teacher');
        foreach ([1 => ['ana', 'ben', 'fay'], 2 => ['cem', 'dua', 'fay']] as $number => $names) {
            $this->groups[$number] = $generator->create_group(['courseid' => $this->course->id, 'name' => "Team $number"]);
            foreach ($names as $name) {
                groups_add_member($this->groups[$number]->id, $this->people[$name]->id);
            }
        }
        $this->instance = $generator->create_module('teamready', $settings + ['course' => $this->course->id]);
        $generator->get_plugin_generator('mod_teamready')->create_questions($this->instance, $questions);
        $this->activity = activity::from_cmid($this->instance->cmid);
    }

    /**
     * Team of a person.
     *
     * @param string $name
     * @return stdClass
     */
    protected function team(string $name): stdClass {
        return teams::require_own($this->activity, $this->people[$name]->id);
    }

    /**
     * Scratches as a person who has seen everything so far.
     *
     * @param string $name
     * @param int $slot
     * @param int $choice 0 is the right one.
     * @return bool
     */
    protected function scratch(string $name, int $slot, int $choice): bool {
        $team = $this->team($name);
        $seen = count(card::scratches($team->id)[$slot] ?? []);
        return card::scratch($this->activity, $team, $this->people[$name]->id, $slot, $choice, $seen);
    }

    /**
     * Expects a plugin error by its key, and gives back what the callback left behind.
     *
     * @param string $key
     * @param callable $callback
     */
    protected function assert_error(string $key, callable $callback): void {
        try {
            $callback();
        } catch (\moodle_exception $e) {
            $this->assertSame($key, $e->errorcode);
            return;
        }
        $this->fail("Expected the error $key");
    }
}
