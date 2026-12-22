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
use mod_teamready\local\individual;
use mod_teamready\local\results;
use mod_teamready\local\teams;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixture.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\local\results::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\local\appeals::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\completion\custom_completion::class)]
/**
 * Appeals, grades, results and completion.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_teamready\local\results
 * @covers     \mod_teamready\local\appeals
 * @covers     \mod_teamready\completion\custom_completion
 */
final class grades_test extends \advanced_testcase {
    use fixture;

    /**
     * Ana answers two of three right alone, team 1 earns 4 + 2 + 0 points, team 2 does nothing.
     *
     * @param array $settings
     */
    private function play(array $settings = []): void {
        $this->make($settings);
        $ana = $this->people['ana']->id;
        $this->activity->set_phase(activity::INDIVIDUAL);
        individual::start($this->activity, $ana);
        foreach ([1 => 0, 2 => 0, 3 => 1] as $slot => $choice) {
            individual::save($this->activity, $ana, $slot, $choice);
        }
        individual::finish($this->activity, $ana);
        $this->activity->set_phase(activity::TEAM);
        $this->scratch('ana', 1, 0);
        $this->scratch('ben', 2, 3);
        $this->scratch('ana', 2, 0);
        $this->scratch('ben', 3, 1);
        $this->activity->set_phase(activity::APPEALS);
    }

    /**
     * Grade of a person in the gradebook.
     *
     * @param string $name
     * @param int $item
     * @return float|null
     */
    private function grade(string $name, int $item): ?float {
        global $CFG;
        require_once($CFG->libdir . '/gradelib.php');
        $userid = $this->people[$name]->id;
        $all = grade_get_grades($this->course->id, 'mod', 'teamready', $this->instance->id, $userid);
        $grade = $all->items[$item]->grades[$userid]->grade ?? null;
        return $grade === null ? null : round((float) $grade, 2);
    }

    /**
     * Both grades arrive when the activity closes, not before.
     */
    public function test_grades_on_close(): void {
        $this->play();
        $this->assertNull($this->grade('ana', results::ITEM_INDIVIDUAL));
        $this->activity->set_phase(activity::CLOSED);
        $this->assertSame(66.67, $this->grade('ana', results::ITEM_INDIVIDUAL));
        $this->assertSame(50.0, $this->grade('ana', results::ITEM_TEAM));
        // Ben took no individual test, but was in the team.
        $this->assertNull($this->grade('ben', results::ITEM_INDIVIDUAL));
        $this->assertSame(50.0, $this->grade('ben', results::ITEM_TEAM));
        // A team that did nothing, and a student without a team, have no grade.
        $this->assertNull($this->grade('cem', results::ITEM_TEAM));
        $this->assertNull($this->grade('eli', results::ITEM_TEAM));
    }

    /**
     * An accepted appeal gives that team full points and sends its grades again; individual grades stay.
     */
    public function test_appeal(): void {
        global $DB;
        $this->play();
        $ana = $this->people['ana']->id;
        $teacher = $this->people['teacher']->id;
        $team = $this->team('ana');
        $this->assert_error('error:fullpoints', fn() => appeals::submit($this->activity, $team, $ana, 1, 'No'));
        $this->assert_error('error:reason', fn() => appeals::submit($this->activity, $team, $ana, 3, '  '));
        $this->assert_error('error:question', fn() => appeals::submit($this->activity, $team, $ana, 9, 'No'));
        appeals::submit($this->activity, $team, $ana, 3, 'First');
        appeals::submit($this->activity, $team, $this->people['ben']->id, 3, 'Better reason');
        $appeal = $DB->get_record('teamready_appeals', [], '*', MUST_EXIST);
        $this->assertSame('Better reason', $appeal->reason);

        $this->activity->set_phase(activity::CLOSED);
        $this->assert_error('error:notnow', fn() => appeals::submit($this->activity, $team, $ana, 2, 'Late'));
        $this->assertSame(50.0, $this->grade('ana', results::ITEM_TEAM));
        appeals::decide($this->activity, $appeal->id, $teacher, true, 'You are right.');
        $this->assertSame(83.33, $this->grade('ana', results::ITEM_TEAM));
        $this->assertSame(83.33, $this->grade('ben', results::ITEM_TEAM));
        $this->assertSame(66.67, $this->grade('ana', results::ITEM_INDIVIDUAL));
        $this->assertNull($this->grade('cem', results::ITEM_TEAM));
        // A decision can be taken back.
        appeals::decide($this->activity, $appeal->id, $teacher, false, 'On second thought, no.');
        $this->assertSame(50.0, $this->grade('ana', results::ITEM_TEAM));
        $this->activity->set_phase(activity::APPEALS);
        $this->assert_error('error:decided', fn() => appeals::submit($this->activity, $team, $ana, 3, 'Again'));
    }

    /**
     * New maximum grades reach the gradebook after closing, and 0 takes an item out.
     */
    public function test_settings_regrade(): void {
        $this->play();
        $this->activity->set_phase(activity::CLOSED);
        $data = (object) ((array) $this->activity->record + ['instance' => $this->instance->id]);
        $data->gradeteam = 10;
        $data->phase = 0;
        teamready_update_instance($data);
        $this->assertSame(5.0, $this->grade('ana', results::ITEM_TEAM));
        $this->activity->reload();
        $this->assertSame(activity::CLOSED, $this->activity->phase());
    }

    /**
     * A student moved to another team after closing gets the grade of that team.
     */
    public function test_moved_after_close(): void {
        $this->play();
        $this->activity->set_phase(activity::CLOSED);
        $ana = $this->people['ana']->id;
        groups_remove_member($this->groups[1]->id, $ana);
        groups_add_member($this->groups[2]->id, $ana);
        teams::follow_groups($this->activity);
        $this->assertNull($this->grade('ana', results::ITEM_TEAM));
        $this->assertSame(66.67, $this->grade('ana', results::ITEM_INDIVIDUAL));
    }

    /**
     * Share right alone against share right at the first scratch.
     */
    public function test_by_question(): void {
        $this->play();
        appeals::submit($this->activity, $this->team('ana'), $this->people['ana']->id, 3, 'Why');
        $rows = results::by_question($this->activity, teams::all($this->activity), true);
        $this->assertSame(['alone' => 1, 'aloneof' => 1, 'first' => 1, 'firstof' => 1, 'appeals' => 0], $rows[1]);
        $this->assertSame(['alone' => 1, 'aloneof' => 1, 'first' => 0, 'firstof' => 1, 'appeals' => 0], $rows[2]);
        $this->assertSame(['alone' => 0, 'aloneof' => 1, 'first' => 0, 'firstof' => 1, 'appeals' => 1], $rows[3]);
    }

    /**
     * Handing in completes the activity, by hand or because the team test opened.
     */
    public function test_completion(): void {
        global $CFG;
        require_once($CFG->libdir . '/completionlib.php');
        $this->make(['completion' => COMPLETION_TRACKING_AUTOMATIC, 'completionindividual' => 1]);
        $this->activity->set_phase(activity::INDIVIDUAL);
        foreach (['ana', 'ben'] as $name) {
            individual::start($this->activity, $this->people[$name]->id);
        }
        individual::finish($this->activity, $this->people['ana']->id);
        $state = fn($name) => (int) (new \completion_info($this->course))
            ->get_data($this->activity->cm, false, $this->people[$name]->id)->completionstate;
        $this->assertSame([COMPLETION_COMPLETE, COMPLETION_INCOMPLETE], [$state('ana'), $state('ben')]);
        $this->activity->set_phase(activity::TEAM);
        $this->assertSame([COMPLETION_COMPLETE, COMPLETION_INCOMPLETE], [$state('ben'), $state('cem')]);
        $details = \core_completion\cm_completion_details::get_instance($this->activity->cm, $this->people['ana']->id);
        $this->assertArrayHasKey('completionindividual', $details->get_details());
    }
}
