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
use mod_teamready\local\results;
use mod_teamready\local\teams;
use mod_teamready\output\pages;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixture.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\local\teams::class)]
#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\output\pages::class)]
/**
 * Teams, group changes and separate groups.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_teamready\local\teams
 * @covers     \mod_teamready\output\pages
 */
final class teams_test extends \advanced_testcase {
    use fixture;

    /**
     * A student in no group and one in two get a clear message, no team, and are shown to the teacher.
     */
    public function test_none_and_several(): void {
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        [$eli, $fay] = [(int) $this->people['eli']->id, (int) $this->people['fay']->id];
        $this->assertSame(teams::NONE, teams::own($this->activity, $eli));
        $this->assertSame(teams::SEVERAL, teams::own($this->activity, $fay));
        $this->assert_error('team:none', fn() => teams::require_own($this->activity, $eli));
        $this->assert_error('team:several', fn() => teams::require_own($this->activity, $fay));
        $problems = teams::problems($this->activity);
        $this->assertSame([$eli], array_map('intval', array_keys($problems[teams::NONE])));
        $this->assertSame([$fay], array_map('intval', array_keys($problems[teams::SEVERAL])));
        $this->setUser($eli);
        $page = pages::student($this->activity, $eli);
        $this->assertSame(get_string('team:none', 'mod_teamready'), $page['problem']);
        $this->assertArrayNotHasKey('card', $page);
        $this->setAdminUser();
        $texts = array_column(pages::teacher($this->activity, get_admin()->id)['warnings'], 'text');
        $this->assertContains(get_string('warn:none1', 'mod_teamready'), $texts);
        $this->assertContains(get_string('warn:several1', 'mod_teamready'), $texts);
    }

    /**
     * A student who changes group mid-test stays in the first team until the teacher decides.
     */
    public function test_group_change_mid_test(): void {
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        $ana = $this->people['ana']->id;
        $first = $this->team('ana')->id;
        $this->scratch('ana', 1, 0);
        $this->scratch('cem', 2, 1);
        groups_remove_member($this->groups[1]->id, $ana);
        groups_add_member($this->groups[2]->id, $ana);
        $this->assertEquals($first, $this->team('ana')->id);
        $this->assertSame([$ana => (int) $this->groups[2]->id], array_map('intval', teams::moves($this->activity)));

        $this->assertSame(1, teams::follow_groups($this->activity));
        $second = $this->team('cem')->id;
        $this->assertEquals($second, $this->team('ana')->id);
        // What was scratched stays with the first team.
        $this->assertCount(1, card::scratches($first));
        $this->assertSame([2], array_keys(card::scratches($second)));
        // Both cards have one scratch, and still an open page must notice that this is another card.
        $this->assertNotSame(card::version($this->activity, $first), card::version($this->activity, $second));
        $this->assertSame([], teams::moves($this->activity));
    }

    /**
     * Leaving every group does not throw a student out, and a deleted group keeps its team.
     */
    public function test_group_removed_mid_test(): void {
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        $first = $this->team('ana');
        groups_delete_group($this->groups[1]->id);
        $team = $this->team('ana');
        $this->assertEquals($first->id, $team->id);
        $this->assertSame('Team 1', $team->name);
        $this->assertTrue($this->scratch('ana', 1, 0));
    }

    /**
     * Someone who joins a group during the team test enters its team, but not afterwards.
     */
    public function test_latecomer(): void {
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        $eli = $this->people['eli']->id;
        groups_add_member($this->groups[2]->id, $eli);
        $this->assertEquals($this->team('cem')->id, $this->team('eli')->id);
        groups_remove_member($this->groups[2]->id, $this->people['fay']->id);
        $this->activity->set_phase(activity::APPEALS);
        $this->assertSame(teams::NONE, teams::own($this->activity, $this->people['fay']->id));
    }

    /**
     * The phase changes before the teams are fixed. A student who is quicker than that keeps team and scratches.
     */
    public function test_scratch_while_teams_are_formed(): void {
        global $DB;
        $this->make();
        $this->activity->set_phase(activity::INDIVIDUAL);
        $DB->set_field('teamready', 'phase', activity::TEAM, ['id' => $this->instance->id]);
        $this->activity->reload();
        $first = $this->team('ana')->id;
        $this->assertTrue($this->scratch('ana', 1, 0));

        teams::form($this->activity);
        $this->assertEquals($first, $this->team('ana')->id);
        $this->assertEquals($first, $this->team('ben')->id);
        $this->assertCount(1, card::scratches($first));
        $this->assertCount(2, teams::all($this->activity));
    }

    /**
     * Going back before anyone scratched frees the teams, so that they follow the groups at the next start.
     */
    public function test_going_back_frees_teams(): void {
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        $this->assertCount(2, teams::all($this->activity));
        $this->activity->set_phase(activity::SETUP);
        $this->assertSame([], teams::all($this->activity));
        groups_remove_member($this->groups[1]->id, $this->people['ana']->id);
        groups_add_member($this->groups[2]->id, $this->people['ana']->id);
        $this->activity->set_phase(activity::TEAM);
        $this->assertSame('Team 2', $this->team('ana')->name);
    }

    /**
     * Only groups of the chosen grouping are teams.
     */
    public function test_grouping(): void {
        $this->make();
        $grouping = $this->getDataGenerator()->create_grouping(['courseid' => $this->course->id]);
        groups_assign_grouping($grouping->id, $this->groups[1]->id);
        $this->activity->record->groupingid = $grouping->id;
        global $DB;
        $DB->set_field('teamready', 'groupingid', $grouping->id, ['id' => $this->instance->id]);
        $this->activity->set_phase(activity::TEAM);
        $this->assertCount(1, teams::all($this->activity));
        $this->assertSame('Team 1', $this->team('fay')->name);
        $this->assertSame(teams::NONE, teams::own($this->activity, $this->people['cem']->id));
    }

    /**
     * Students without a team are spread evenly, and the names are free.
     */
    public function test_spread(): void {
        $this->make();
        for ($i = 0; $i < 6; $i++) {
            $this->getDataGenerator()->create_and_enrol($this->course, 'student');
        }
        $this->assert_error('error:teamcount', fn() => teams::spread($this->activity, 8));
        $this->assertSame(3, teams::spread($this->activity, 3));
        $sizes = array_map(fn($group) => count(groups_get_members($group->id)), teams::groups($this->activity));
        $names = array_column(teams::groups($this->activity), 'name');
        $this->assertSame(['Team 1', 'Team 2', 'Team 3', 'Team 4', 'Team 5'], array_values($names));
        $new = array_slice(array_values($sizes), 2);
        sort($new);
        $this->assertSame([2, 2, 3], $new);
        $this->assert_error('error:everyoneplaced', fn() => teams::spread($this->activity, 1));
    }

    /**
     * In separate groups a teacher sees only the teams of their own groups, also when deciding appeals.
     */
    public function test_separate_groups(): void {
        global $DB;
        $this->make(['groupmode' => SEPARATEGROUPS]);
        $helper = $this->people['helper']->id;
        groups_add_member($this->groups[1]->id, $helper);
        $this->activity->set_phase(activity::TEAM);
        $this->activity->set_phase(activity::APPEALS);
        foreach (['ana', 'cem'] as $name) {
            appeals::submit($this->activity, $this->team($name), $this->people[$name]->id, 1, "From $name");
        }
        $this->setUser($helper);
        $this->assertSame([(int) $this->groups[1]->id], $this->activity->visible_groups($helper));
        $progress = pages::progress($this->activity, $helper);
        $this->assertSame(['Team 1'], array_column($progress['teams'], 'name'));
        $page = pages::appeals($this->activity, $helper);
        $this->assertSame(['From ana'], array_column($page['appeals'], 'reason'));
        global $OUTPUT;
        $people = pages::results($this->activity, $helper, $OUTPUT)['people'];
        $this->assertEqualsCanonicalizing(['Ana Student', 'Ben Student'], array_column($people, 'name'));
        $other = $DB->get_field('teamready_appeals', 'id', ['userid' => $this->people['cem']->id]);
        $this->assert_error('error:otherteam', fn() => appeals::decide($this->activity, $other, $helper, true, ''));
        $this->assertEquals(appeals::WAITING, $DB->get_field('teamready_appeals', 'status', ['id' => $other]));
        // A teacher with access to all groups sees both.
        $this->assertCount(2, pages::appeals($this->activity, $this->people['teacher']->id)['appeals']);
    }

    /**
     * A teacher outside every group sees nothing in separate groups, and is told why. In visible groups they see all.
     */
    public function test_teacher_outside_every_group(): void {
        $this->make(['groupmode' => SEPARATEGROUPS]);
        $helper = $this->people['helper']->id;
        $this->activity->set_phase(activity::TEAM);
        $this->setUser($helper);
        $progress = pages::progress($this->activity, $helper);
        $this->assertTrue($progress['nogroup']);
        $this->assertSame([], $progress['teams']);
        global $OUTPUT;
        $this->assertSame([], pages::results($this->activity, $helper, $OUTPUT)['people']);
        $status = external\get_status::execute($this->instance->cmid);
        $clean = \core_external\external_api::clean_returnvalue(external\get_status::execute_returns(), $status);
        $this->assertSame([], $clean['progress']['teams']);

        global $DB;
        $DB->set_field('course_modules', 'groupmode', VISIBLEGROUPS, ['id' => $this->instance->cmid]);
        rebuild_course_cache($this->course->id, true);
        $this->assertCount(2, pages::progress(activity::from_cmid($this->instance->cmid), $helper)['teams']);
    }

    /**
     * Before the team test, progress follows the groups as they are.
     */
    public function test_progress_before_teams(): void {
        $this->make();
        $this->activity->set_phase(activity::INDIVIDUAL);
        local\individual::start($this->activity, $this->people['ana']->id);
        local\individual::finish($this->activity, $this->people['ana']->id);
        $rows = results::progress($this->activity, null);
        $this->assertSame([2, 2], array_column($rows, 'members'));
        $this->assertSame([1, 0], array_column($rows, 'finished'));
    }
}
