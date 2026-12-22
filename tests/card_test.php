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
use mod_teamready\local\individual;
use mod_teamready\local\questions;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/fixture.php');

#[\PHPUnit\Framework\Attributes\CoversClass(\mod_teamready\local\card::class)]
/**
 * The scratch card.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 * @covers     \mod_teamready\local\card
 */
final class card_test extends \advanced_testcase {
    use fixture;

    /**
     * Points fall with each wrong scratch, and who scratched is kept.
     */
    public function test_scratch(): void {
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        $this->assertTrue($this->scratch('ana', 1, 2));
        $this->assertTrue($this->scratch('ben', 1, 0));
        $this->assertTrue($this->scratch('ana', 2, 0));
        $team = $this->team('ana');
        $points = card::points($this->activity, $team->id);
        $this->assertSame([2.0, 4.0, 0.0], array_values(array_column($points, 'points')));
        $scratches = card::scratches($team->id);
        $this->assertEquals([$this->people['ana']->id, $this->people['ben']->id], array_column($scratches[1], 'userid'));
        // The other team has a card of its own.
        $this->assertSame([], card::scratches($this->team('cem')->id));
    }

    /**
     * Two members scratch at the same moment: both saw nothing scratched, only the first one counts.
     */
    public function test_two_members_at_once(): void {
        global $DB;
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        $team = $this->team('ana');
        $other = activity::from_cmid($this->instance->cmid);
        $this->assertTrue(card::scratch($this->activity, $team, $this->people['ana']->id, 1, 1, 0));
        $this->assertFalse(card::scratch($other, $team, $this->people['ben']->id, 1, 2, 0));
        $this->assertFalse(card::scratch($other, $team, $this->people['ben']->id, 1, 1, 0));
        $this->assertSame(1, $DB->count_records('teamready_scratches'));
        // Another question is not touched by it.
        $this->assertTrue(card::scratch($other, $team, $this->people['ben']->id, 2, 2, 0));
    }

    /**
     * While one member holds the lock of a question the other waits for it, and every lock is given back.
     */
    public function test_lock_is_released(): void {
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        $team = $this->team('ana');
        $this->scratch('ana', 1, 0);
        $this->assert_error('error:scratchdone', fn() => $this->scratch('ben', 1, 1));
        $lock = activity::lock("card_{$team->id}_1");
        $this->assertNotNull($lock);
        $lock->release();
    }

    /**
     * What is scratched stays scratched, and a solved question is closed.
     */
    public function test_refused(): void {
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        $this->scratch('ana', 1, 1);
        $this->assert_error('error:scratchdone', fn() => $this->scratch('ana', 1, 1));
        $this->assert_error('error:question', fn() => $this->scratch('ana', 1, 7));
        $this->assert_error('error:question', fn() => $this->scratch('ana', 8, 0));
        $this->scratch('ana', 1, 0);
        $this->assert_error('error:scratchdone', fn() => $this->scratch('ana', 1, 2));
        $stale = activity::from_cmid($this->instance->cmid);
        $this->activity->set_phase(activity::APPEALS);
        $this->assert_error('error:notnow', fn() => card::scratch(
            $stale,
            $this->team('ana'),
            $this->people['ana']->id,
            2,
            0,
            0
        ));
    }

    /**
     * Until it is scratched, nothing sent to the browser depends on which option is right.
     */
    public function test_right_answer_stays_on_the_server(): void {
        $this->make();
        $this->activity->set_phase(activity::INDIVIDUAL);
        $ana = $this->people['ana'];
        $this->setUser($ana);
        individual::start($this->activity, $ana->id);
        individual::save($this->activity, $ana->id, 1, 0);
        $test = external\get_individual::execute($this->instance->cmid);
        $this->assert_no_hint($test['questions']);
        $saved = external\save_answer::execute($this->instance->cmid, 2, 0);
        $this->assertSame(['answered' => 2], $saved);

        $this->setAdminUser();
        $this->activity->set_phase(activity::TEAM);
        $this->setUser($ana);
        $this->scratch('ana', 1, 1);
        $state = external\get_card::execute($this->instance->cmid);
        $clean = \core_external\external_api::clean_returnvalue(external\get_card::execute_returns(), $state);
        $questions = $clean['card']['questions'];
        foreach ($questions as $question) {
            $this->assertFalse($question['solved']);
            foreach ($question['options'] as $option) {
                $this->assertFalse($option['right']);
                $this->assertSame($question['slot'] == 1 && $option['choice'] == 1, $option['wrong']);
            }
        }
        // The own answer is marked, not whether it was right.
        $this->assertTrue($questions[0]['options'][0]['mine']);
        $this->assert_no_hint(array_slice($state['card']['questions'], 1));

        // The page itself says no more than the service.
        global $OUTPUT;
        $html = $OUTPUT->render_from_template(
            'mod_teamready/student',
            \mod_teamready\output\pages::student($this->activity, $ana->id)
        );
        $this->assertStringNotContainsString('is-right', $html);
        $this->assertStringNotContainsString(get_string('card:right', 'mod_teamready') . '</span>', $html);

        $this->scratch('ana', 1, 0);
        $state = external\get_card::execute($this->instance->cmid);
        $this->assertTrue($state['card']['questions'][0]['options'][0]['right']);
    }

    /**
     * The right option of a question looks like the others apart from its text, letter and place, and the student's own mark.
     *
     * @param array[] $questions
     */
    private function assert_no_hint(array $questions): void {
        foreach ($questions as $question) {
            $shapes = [];
            foreach ($question['options'] as $option) {
                unset($option['choice'], $option['letter'], $option['text'], $option['mine'], $option['chosen']);
                $shapes[] = json_encode($option);
            }
            $this->assertCount(1, array_unique($shapes));
            $this->assertStringNotContainsString('fraction', json_encode($question));
            $this->assertStringNotContainsString('feedback', json_encode($question));
        }
    }

    /**
     * Everyone gets the same letters, also when the question shuffles its options.
     */
    public function test_same_letters_for_all(): void {
        global $DB;
        $this->make();
        $DB->set_field('qtype_multichoice_options', 'shuffleanswers', 1);
        \question_bank::notify_question_edited($DB->get_field('question', 'id', ['name' => 'Q1']));
        \cache_helper::purge_by_definition('core', 'questiondata');
        $this->activity->set_phase(activity::INDIVIDUAL);
        $first = questions::display($this->activity);
        $second = questions::display(activity::from_cmid($this->instance->cmid));
        $this->assertSame($first, $second);
    }

    /**
     * With shuffled options the place of the right answer changes, and every part agrees where it is.
     */
    public function test_shuffled_options(): void {
        global $DB;
        $this->make([], 6);
        $DB->set_field('qtype_multichoice_options', 'shuffleanswers', 1);
        foreach ($DB->get_fieldset_select('question', 'id', "qtype = 'multichoice'") as $id) {
            \question_bank::notify_question_edited($id);
        }
        $this->activity->set_phase(activity::TEAM);
        $team = $this->team('ana');
        $places = [];
        foreach (questions::display($this->activity) as $slot => $question) {
            $right = array_search('One', array_map(fn($option) => trim(strip_tags($option['text'])), $question['options']));
            $places[$slot] = $right;
            $this->assertSame($right, questions::right_choice($this->activity, $slot));
            foreach (array_keys($question['options']) as $choice) {
                $this->assertSame($choice === $right, questions::is_right($this->activity, $slot, $choice));
            }
            $this->scratch('ana', $slot, $right);
            $card = card::export($this->activity, $team, $this->people['ana']->id)['questions'][$slot - 1];
            $this->assertTrue($card['solved']);
            $this->assertSame($right, array_search(true, array_column($card['options'], 'right')));
        }
        // Six shuffled questions with the right answer first in all would mean that nothing was shuffled.
        $this->assertNotSame([0], array_values(array_unique($places)));
    }

    /**
     * After the team test the right option shows, scratched or not.
     */
    public function test_right_shows_after(): void {
        $this->make();
        $this->activity->set_phase(activity::TEAM);
        $team = $this->team('ana');
        $this->activity->set_phase(activity::APPEALS);
        $card = card::export($this->activity, $team, $this->people['ana']->id);
        $this->assertSame([true, false, false, false], array_column($card['questions'][0]['options'], 'right'));
        $this->assertSame([false, false, false, false], array_column($card['questions'][0]['options'], 'open'));
    }
}
