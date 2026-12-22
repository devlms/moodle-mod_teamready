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
use mod_teamready\local\individual;
use mod_teamready\local\questions;
use mod_teamready\local\teams;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixture.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\local\activity::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\local\individual::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\task\open_phases::class)]
/**
 * Moving between phases, by hand and by date, and the individual test.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_teamready\local\activity
 * @covers     \mod_teamready\local\individual
 * @covers     \mod_teamready\task\open_phases
 */
final class phases_test extends \advanced_testcase {
    use fixture;

    /**
     * Nothing opens without questions.
     */
    public function test_needs_questions(): void {
        $this->make([], 0);
        $this->assert_error('error:noquestions', fn() => $this->activity->set_phase(activity::INDIVIDUAL));
    }

    /**
     * Questions are fixed once the test has started.
     */
    public function test_questions_locked(): void {
        $this->make();
        $this->activity->set_phase(activity::INDIVIDUAL);
        $this->assert_error('error:started', fn() => questions::remove($this->activity, 1));
        $this->assertSame(3, questions::count($this->activity));
    }

    /**
     * One attempt per student, answers can change until it is handed in.
     */
    public function test_individual(): void {
        $this->make();
        $ana = $this->people['ana']->id;
        $this->assert_error('error:notnow', fn() => individual::start($this->activity, $ana));
        $this->activity->set_phase(activity::INDIVIDUAL);
        $first = individual::start($this->activity, $ana);
        $this->assertEquals($first->id, individual::start($this->activity, $ana)->id);
        individual::save($this->activity, $ana, 1, 2);
        individual::save($this->activity, $ana, 1, 0);
        individual::save($this->activity, $ana, 2, 1);
        $this->assert_error('error:question', fn() => individual::save($this->activity, $ana, 1, 4));
        $this->assert_error('error:question', fn() => individual::save($this->activity, $ana, 9, 0));
        individual::finish($this->activity, $ana);
        $this->assertEquals(1, individual::get($this->activity, $ana)->rightcount);
        $this->assert_error('error:handedin', fn() => individual::save($this->activity, $ana, 2, 0));
        $this->assert_error('error:handedin', fn() => individual::finish($this->activity, $ana));
    }

    /**
     * A late attempt is refused once the team test is open, and an open one is handed in with what was saved.
     */
    public function test_late_individual_attempt(): void {
        $this->make();
        [$ana, $ben] = [$this->people['ana']->id, $this->people['ben']->id];
        $this->activity->set_phase(activity::INDIVIDUAL);
        individual::start($this->activity, $ana);
        individual::save($this->activity, $ana, 1, 0);

        // This page was loaded before the teacher opened the team test.
        $stale = activity::from_cmid($this->instance->cmid);
        $this->activity->set_phase(activity::TEAM);

        $attempt = individual::get($this->activity, $ana);
        $this->assertGreaterThan(0, $attempt->timefinish);
        $this->assertEquals(1, $attempt->autofinished);
        $this->assertEquals(1, $attempt->rightcount);
        $this->assertSame(activity::INDIVIDUAL, $stale->phase());
        $this->assert_error('error:notnow', fn() => individual::save($stale, $ana, 2, 0));
        $stale = activity::from_cmid($this->instance->cmid);
        $stale->record->phase = activity::INDIVIDUAL;
        $this->assert_error('error:notnow', fn() => individual::start($stale, $ben));
        $this->assertNull(individual::get($this->activity, $ben));
        $this->assertCount(1, individual::responses($attempt->id));
    }

    /**
     * Going back reopens the tests the plugin closed, not those students handed in.
     */
    public function test_go_back(): void {
        global $DB;
        $this->make();
        [$ana, $ben] = [$this->people['ana']->id, $this->people['ben']->id];
        $this->activity->set_phase(activity::INDIVIDUAL);
        individual::start($this->activity, $ana);
        individual::start($this->activity, $ben);
        individual::finish($this->activity, $ben);
        $this->activity->set_phase(activity::TEAM);
        $this->activity->set_phase(activity::INDIVIDUAL);
        $this->assertEquals(0, individual::get($this->activity, $ana)->timefinish);
        $this->assertGreaterThan(0, individual::get($this->activity, $ben)->timefinish);
        $this->assertSame(0, $DB->count_records('teamready_members'));
        $this->assert_error('error:attempted', fn() => $this->activity->set_phase(activity::SETUP));

        $this->activity->set_phase(activity::TEAM);
        $this->scratch('ana', 1, 1);
        $this->assert_error('error:scratched', fn() => $this->activity->set_phase(activity::INDIVIDUAL));
        $this->assertSame(activity::TEAM, $this->activity->phase());
    }

    /**
     * Once the appeals showed the right answers, no test opens again.
     */
    public function test_no_way_back_after_answers(): void {
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        $this->activity->set_phase(activity::APPEALS);
        foreach ([activity::TEAM, activity::INDIVIDUAL, activity::SETUP] as $phase) {
            $this->assert_error('error:answersshown', fn() => $this->activity->set_phase($phase));
        }
        $this->assertArrayNotHasKey('back', \mod_teamready\output\pages::teacher($this->activity, get_admin()->id));
        $this->activity->set_phase(activity::CLOSED);
        $this->assert_error('error:answersshown', fn() => $this->activity->set_phase(activity::TEAM));
        $this->activity->set_phase(activity::APPEALS);
        $this->assertSame(activity::APPEALS, $this->activity->phase());
    }

    /**
     * Back to setup throws the question usage away, so questions can change again.
     */
    public function test_back_to_setup(): void {
        global $DB;
        $this->make();
        $this->activity->set_phase(activity::INDIVIDUAL);
        $usage = $this->activity->record->qubaid;
        $this->activity->set_phase(activity::SETUP);
        $this->assertNull($this->activity->record->qubaid);
        $this->assertFalse($DB->record_exists('question_usages', ['id' => $usage]));
        questions::remove($this->activity, 1);
        $this->activity->set_phase(activity::INDIVIDUAL);
        $this->assertCount(2, questions::display($this->activity));
    }

    /**
     * The task opens the last phase whose date has passed, and forms teams on the way.
     */
    public function test_dates(): void {
        global $DB;
        $this->make(['timeindividual' => time() - 200, 'timeteam' => time() - 100, 'timeappeals' => time() + 500]);
        (new task\open_phases())->execute();
        $this->activity->reload();
        $this->assertSame(activity::TEAM, $this->activity->phase());
        $this->assertCount(2, teams::all($this->activity));

        // A teacher who goes back is not overruled a minute later.
        $this->activity->set_phase(activity::INDIVIDUAL);
        (new task\open_phases())->execute();
        $this->activity->reload();
        $this->assertSame(activity::INDIVIDUAL, $this->activity->phase());
        $this->assertEquals(0, $this->activity->record->timeteam);
        $this->assertGreaterThan(time(), $this->activity->record->timeappeals);
    }

    /**
     * Without questions a date does nothing, and the task goes on.
     */
    public function test_dates_without_questions(): void {
        $this->make(['timeindividual' => time() - 200], 0);
        (new task\open_phases())->execute();
        $this->activity->reload();
        $this->assertSame(activity::SETUP, $this->activity->phase());
    }

    /**
     * Each move is logged.
     */
    public function test_event(): void {
        $this->make();
        $sink = $this->redirectEvents();
        $this->activity->set_phase(activity::INDIVIDUAL);
        $events = array_filter($sink->get_events(), fn($event) => $event instanceof event\phase_changed);
        $event = reset($events);
        $this->assertSame(['from' => 0, 'to' => 1], $event->other);
        $this->assertNotEmpty($event->get_description());
        $this->assertNotEmpty($event->get_url());
    }
}
