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
use mod_teamready\local\appeals;
use mod_teamready\local\card;
use mod_teamready\local\individual;
use mod_teamready\local\questions;
use mod_teamready\local\teams;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once(__DIR__ . '/fixture.php');
require_once($CFG->dirroot . '/backup/util/includes/backup_includes.php');
require_once($CFG->dirroot . '/backup/util/includes/restore_includes.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\restore_teamready_activity_structure_step::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\backup_teamready_activity_structure_step::class)]
/**
 * Backup, restore, duplicate, reset and delete.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \restore_teamready_activity_structure_step
 * @covers     \backup_teamready_activity_structure_step
 */
final class backup_test extends \advanced_testcase {
    use fixture;

    /**
     * Plays until the appeals phase.
     */
    private function play(): void {
        $this->make();
        $this->activity->set_phase(activity::INDIVIDUAL);
        individual::start($this->activity, $this->people['ana']->id);
        individual::save($this->activity, $this->people['ana']->id, 1, 0);
        $this->activity->set_phase(activity::TEAM);
        $this->scratch('ana', 1, 1);
        $this->scratch('ben', 1, 0);
        $this->activity->set_phase(activity::APPEALS);
        appeals::submit($this->activity, $this->team('ana'), $this->people['ana']->id, 1, 'Because');
    }

    /**
     * Backs the course up and restores it as a new one.
     *
     * @param bool $users
     * @return activity The copy.
     */
    private function copy_course(bool $users): activity {
        global $DB;
        $admin = get_admin()->id;
        $backup = new \backup_controller(
            \backup::TYPE_1COURSE,
            $this->course->id,
            \backup::FORMAT_MOODLE,
            \backup::INTERACTIVE_NO,
            $users ? \backup::MODE_GENERAL : \backup::MODE_IMPORT,
            $admin
        );
        $id = $backup->get_backupid();
        $backup->execute_plan();
        $file = $backup->get_results()['backup_destination'] ?? null;
        $backup->destroy();
        if ($file) {
            $id = 'teamready_test';
            $file->extract_to_pathname(get_file_packer('application/vnd.moodle.backup'), make_backup_temp_directory($id));
        }
        $target = \restore_dbops::create_new_course('Copy', 'COPY', $this->course->category);
        $restore = new \restore_controller(
            $id,
            $target,
            \backup::INTERACTIVE_NO,
            $users ? \backup::MODE_GENERAL : \backup::MODE_IMPORT,
            $admin,
            \backup::TARGET_NEW_COURSE
        );
        $this->assertTrue($restore->execute_precheck());
        $restore->execute_plan();
        $restore->destroy();
        return activity::from_instance($DB->get_field('teamready', 'id', ['course' => $target], MUST_EXIST));
    }

    /**
     * With student data everything comes back, and the test goes on in the copy.
     */
    public function test_with_users(): void {
        global $DB;
        $this->play();
        $copy = $this->copy_course(true);
        $this->assertSame(activity::APPEALS, $copy->phase());
        $this->assertNotEquals($this->activity->record->qubaid, $copy->record->qubaid);
        $this->assertCount(3, questions::picked($copy));
        $this->assertCount(3, questions::display($copy));
        $team = teams::require_own($copy, $this->people['ana']->id);
        $this->assertNotEquals($this->team('ana')->id, $team->id);
        $this->assertSame(2.0, card::points($copy, $team->id)[1]['points']);
        $this->assertSame('Because', appeals::of_team($team->id)[1]->reason);
        $attempt = individual::get($copy, $this->people['ana']->id);
        $this->assertEquals(1, $attempt->rightcount);
        $this->assertCount(1, individual::responses($attempt->id));
        $groupid = $DB->get_field('teamready_teams', 'groupid', ['id' => $team->id]);
        $this->assertEquals($copy->course->id, $DB->get_field('groups', 'courseid', ['id' => $groupid]));
        // Its questions are its own copies.
        $this->assertSame([], array_intersect(
            array_column(questions::picked($this->activity), 'questionid'),
            array_column(questions::picked($copy), 'questionid')
        ));
        $copy->set_phase(activity::CLOSED);
        $this->assertNotEmpty($copy->record->timegraded);
    }

    /**
     * Without student data the copy starts at the beginning with the same questions.
     */
    public function test_without_users(): void {
        $this->play();
        $copy = $this->copy_course(false);
        $this->assertSame(activity::SETUP, $copy->phase());
        $this->assertNull($copy->record->qubaid);
        $this->assertCount(3, questions::picked($copy));
        $this->assertSame([], teams::all($copy));
        $copy->set_phase(activity::INDIVIDUAL);
        $this->assertCount(3, questions::display($copy));
    }

    /**
     * The duplicate button on the course page.
     */
    public function test_duplicate(): void {
        global $CFG;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->play();
        if (method_exists(\core_courseformat\local\cmactions::class, 'duplicate')) {
            $new = \core_courseformat\formatactions::cm($this->course)->duplicate($this->instance->cmid);
        } else {
            $new = duplicate_module($this->course, get_coursemodule_from_id('teamready', $this->instance->cmid));
        }
        $copy = activity::from_cmid($new->id);
        $this->assertSame(activity::SETUP, $copy->phase());
        $this->assertCount(3, questions::picked($copy));
    }

    /**
     * Course reset clears what students did and keeps the questions.
     */
    public function test_reset(): void {
        global $DB;
        $this->play();
        $this->activity->set_phase(activity::CLOSED);
        $usage = $this->activity->record->qubaid;
        reset_course_userdata((object) ['id' => $this->course->id, 'courseid' => $this->course->id, 'reset_teamready' => 1]);
        foreach (['attempts', 'responses', 'teams', 'members', 'scratches', 'appeals'] as $table) {
            $this->assertSame(0, $DB->count_records("teamready_$table"), $table);
        }
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $usage]));
        $this->activity->reload();
        $this->assertSame(activity::SETUP, $this->activity->phase());
        $this->assertCount(3, questions::picked($this->activity));
    }

    /**
     * Deleting the activity leaves nothing behind.
     */
    public function test_delete(): void {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/course/lib.php');
        $this->play();
        $usage = $this->activity->record->qubaid;
        if (method_exists(\core_courseformat\local\cmactions::class, 'delete')) {
            \core_courseformat\formatactions::cm($this->course)->delete($this->instance->cmid);
        } else {
            course_delete_module($this->instance->cmid);
        }
        foreach (['', '_slots', '_attempts', '_responses', '_teams', '_members', '_scratches', '_appeals'] as $table) {
            $this->assertSame(0, $DB->count_records("teamready$table"), $table);
        }
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $usage]));
        $this->assertFalse($DB->record_exists('question_references', ['component' => 'mod_teamready']));
    }
}
