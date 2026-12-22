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

use mod_teamready\local\activity;
use mod_teamready\local\questions;

/**
 * Test data generator.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_teamready_generator extends testing_module_generator {
    /**
     * Creates an activity with sensible settings.
     *
     * @param array|stdClass|null $record
     * @param array|null $options
     * @return stdClass
     */
    public function create_instance($record = null, ?array $options = null) {
        $record = (object) (array) $record;
        $record->pointspertry ??= '4,2,1,0';
        foreach (['gradeindividual' => 100, 'gradeteam' => 100] as $field => $value) {
            $record->$field ??= $value;
        }
        foreach (['groupingid', 'timeindividual', 'timeteam', 'timeappeals', 'timeclosed', 'completionindividual'] as $field) {
            $record->$field ??= 0;
        }
        return parent::create_instance($record, (array) $options);
    }

    /**
     * Writes multiple choice questions in the activity's own bank and picks them. Option A of each is the right one.
     *
     * @param stdClass $instance
     * @param int $number
     * @return stdClass[] The questions.
     */
    public function create_questions(stdClass $instance, int $number): array {
        $bank = $this->datagenerator->get_plugin_generator('core_question');
        $context = context_module::instance($instance->cmid);
        $category = $bank->create_question_category(['contextid' => $context->id, 'name' => 'Readiness']);
        $made = [];
        for ($i = 1; $i <= $number; $i++) {
            $made[] = $bank->create_question('multichoice', 'one_of_four', [
                'category' => $category->id, 'name' => "Q$i", 'shuffleanswers' => 0,
                'questiontext' => ['text' => "<p>Question text $i</p>", 'format' => FORMAT_HTML],
            ]);
        }
        questions::add(activity::from_cmid($instance->cmid), array_column($made, 'id'));
        return $made;
    }

    /**
     * Behat: questions for an activity.
     *
     * @param array $data With teamready (instance id) and number.
     */
    public function create_question_set(array $data): void {
        global $DB;
        $instance = $DB->get_record('teamready', ['id' => $data['teamreadyid']], '*', MUST_EXIST);
        $instance->cmid = get_coursemodule_from_instance('teamready', $instance->id)->id;
        $this->create_questions($instance, (int) $data['number']);
    }

    /**
     * Behat: opens a phase.
     *
     * @param array $data With teamreadyid and phase, such as "team".
     */
    public function create_phase(array $data): void {
        activity::from_instance($data['teamreadyid'])->set_phase(array_search($data['phase'], activity::NAMES));
    }

    /**
     * Behat: a team scratches an option.
     *
     * @param array $data With teamreadyid, userid, question and option (a letter).
     */
    public function create_scratch(array $data): void {
        $activity = activity::from_instance($data['teamreadyid']);
        $team = \mod_teamready\local\teams::require_own($activity, $data['userid']);
        $seen = count(\mod_teamready\local\card::scratches($team->id)[$data['question']] ?? []);
        \mod_teamready\local\card::scratch(
            $activity,
            $team,
            $data['userid'],
            (int) $data['question'],
            ord($data['option']) - 65,
            $seen
        );
    }
}
