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

namespace mod_teamready\privacy;

use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use mod_teamready\local\activity;
use mod_teamready\local\appeals;
use mod_teamready\local\individual;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../fixture.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\privacy\provider::class)]
/**
 * Export and deletion of personal data.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_teamready\privacy\provider
 */
final class provider_test extends \core_privacy\tests\provider_testcase {
    use \mod_teamready\fixture;

    /**
     * Ana takes the test and scratches, Ben scratches and appeals, the teacher decides.
     */
    private function play(): void {
        global $DB;
        $this->make();
        $this->activity->set_phase(activity::INDIVIDUAL);
        individual::start($this->activity, $this->people['ana']->id);
        individual::save($this->activity, $this->people['ana']->id, 1, 0);
        $this->activity->set_phase(activity::TEAM);
        $this->scratch('ana', 1, 1);
        $this->scratch('ben', 2, 1);
        $this->activity->set_phase(activity::APPEALS);
        appeals::submit($this->activity, $this->team('ben'), $this->people['ben']->id, 2, 'Because');
        $appeal = $DB->get_field('teamready_appeals', 'id', []);
        appeals::decide($this->activity, $appeal, $this->people['teacher']->id, true, 'Fine');
    }

    /**
     * Everyone with data is found.
     */
    public function test_find(): void {
        $this->play();
        $list = new userlist($this->activity->context, 'mod_teamready');
        provider::get_users_in_context($list);
        $expected = array_map(fn($name) => (int) $this->people[$name]->id, ['ana', 'ben', 'cem', 'dua', 'teacher']);
        $this->assertEqualsCanonicalizing($expected, $list->get_userids());
        foreach (['ana' => 1, 'teacher' => 1, 'eli' => 0] as $name => $count) {
            $this->assertCount($count, provider::get_contexts_for_userid($this->people[$name]->id));
        }
    }

    /**
     * The export holds what the person did.
     */
    public function test_export(): void {
        $this->play();
        $this->export_context_data_for_user($this->people['ana']->id, $this->activity->context, 'mod_teamready');
        $data = writer::with_context($this->activity->context)->get_data([]);
        $this->assertSame('Team 1', $data->team);
        $this->assertCount(1, $data->individual['answers']);
        $this->assertSame('B', $data->scratches[0]['answer']);
        $this->assertSame([], $data->appeals);
    }

    /**
     * Deleting a person keeps the card of the team, without the name.
     */
    public function test_delete_user(): void {
        global $DB;
        $this->play();
        $ben = $this->people['ben'];
        $context = $this->activity->context;
        provider::delete_data_for_user(new approved_contextlist($ben, 'mod_teamready', [$context->id]));
        $this->assertCount(0, provider::get_contexts_for_userid($ben->id));
        $this->assertSame(2, $DB->count_records('teamready_scratches'));
        $this->assertSame(1, $DB->count_records('teamready_appeals', ['userid' => 0]));
        provider::delete_data_for_users(new approved_userlist($context, 'mod_teamready', [
            $this->people['ana']->id, $this->people['teacher']->id,
        ]));
        $this->assertSame(0, $DB->count_records('teamready_attempts'));
        $this->assertSame(0, $DB->count_records('teamready_responses'));
        $this->assertSame(2, $DB->count_records('teamready_members'));
        provider::delete_data_for_all_users_in_context($context);
        $this->assertSame(0, $DB->count_records('teamready_teams'));
        $this->assertSame(3, $DB->count_records('teamready_slots'));
    }
}
