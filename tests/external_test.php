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

use core_external\external_api;
use mod_teamready\local\activity;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixture.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\external\base::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\external\get_card::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\external\scratch::class)]
/**
 * The whole path through the web services, as the app would do it.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_teamready\external\base
 * @covers     \mod_teamready\external\get_card
 * @covers     \mod_teamready\external\scratch
 */
final class external_test extends \advanced_testcase {
    use fixture;

    /**
     * Calls a service and checks its answer against its description.
     *
     * @param string $name
     * @param mixed ...$args
     * @return array
     */
    private function call(string $name, ...$args): array {
        $class = "\\mod_teamready\\external\\$name";
        return external_api::clean_returnvalue(
            $class::execute_returns(),
            $class::execute($this->instance->cmid, ...$args)
        );
    }

    /**
     * Individual test, card, appeal.
     */
    public function test_path(): void {
        global $DB;
        $this->make();
        $this->activity->set_phase(activity::INDIVIDUAL);
        $this->setUser($this->people['ana']);
        $this->call('view');
        $this->assertSame(['phase' => 1, 'teacher' => false], $this->call('get_status'));
        $this->call('start_individual');
        $this->assertSame(['answered' => 1], $this->call('save_answer', 1, 0));
        $test = $this->call('get_individual');
        $this->assertFalse($test['handedin']);
        $this->assertTrue($test['questions'][0]['options'][0]['chosen']);
        $this->assert_error('error:notnow', fn() => $this->call('get_card'));
        $this->call('finish_individual');

        $this->setAdminUser();
        $this->activity->set_phase(activity::TEAM);
        $this->setUser($this->people['ana']);
        $state = $this->call('get_card');
        $this->assertTrue($state['running']);
        $same = $this->call('get_card', $state['card']['version']);
        $this->assertFalse($same['changed']);
        $this->assertArrayNotHasKey('card', $same);
        $state = $this->call('scratch', 1, 2, 0);
        $this->assertSame('', $state['message']);
        $this->assertSame('2', $state['card']['questions'][0]['next']);

        // Ben still sees the card as it was.
        $this->setUser($this->people['ben']);
        $state = $this->call('scratch', 1, 1, 0);
        $this->assertSame(get_string('card:faster', 'mod_teamready', 1), $state['message']);
        $this->assertSame(1, $DB->count_records('teamready_scratches'));

        $this->setAdminUser();
        $this->activity->set_phase(activity::APPEALS);
        $this->setUser($this->people['ben']);
        $this->call('submit_appeal', 1, 'The book says otherwise.');
        $this->assertSame(1, $DB->count_records('teamready_appeals', ['userid' => $this->people['ben']->id]));

        $this->setUser($this->people['teacher']);
        $status = $this->call('get_status');
        $this->assertTrue($status['teacher']);
        $this->assertCount(2, $status['progress']['teams']);
    }

    /**
     * Teachers and outsiders cannot take part.
     */
    public function test_access(): void {
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        $this->setUser($this->people['helper']);
        $this->assert_error('nopermissions', fn() => $this->call('scratch', 1, 0, 0));
        $this->setUser($this->getDataGenerator()->create_user());
        $this->assert_error('requireloginerror', fn() => $this->call('get_card'));
    }
}
