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

/**
 * Restore structure of mod_teamready.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Puts the backup back.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class restore_teamready_activity_structure_step extends restore_questions_activity_structure_step {
    /**
     * Paths in the file.
     *
     * @return restore_path_element[]
     */
    protected function define_structure() {
        $root = '/activity/teamready';
        $teamready = new restore_path_element('teamready', $root);
        $slot = new restore_path_element('teamready_slot', "$root/slots/slot");
        $paths = [$teamready, $slot];
        $this->add_question_references($slot, $paths);
        if ($this->get_setting_value('userinfo')) {
            $this->add_question_usages($teamready, $paths);
            $paths[] = new restore_path_element('teamready_attempt', "$root/individualtests/individualtest");
            $paths[] = new restore_path_element(
                'teamready_response',
                "$root/individualtests/individualtest/individualanswers/individualanswer"
            );
            $paths[] = new restore_path_element('teamready_team', "$root/teams/team");
            $paths[] = new restore_path_element('teamready_member', "$root/teams/team/members/member");
            $paths[] = new restore_path_element('teamready_scratch', "$root/teams/team/scratches/scratch");
            $paths[] = new restore_path_element('teamready_appeal', "$root/teams/team/appeals/appeal");
        }
        return $this->prepare_activity_structure($paths);
    }

    /**
     * The activity. Without student data it goes back to the start.
     *
     * @param array $data
     */
    protected function process_teamready($data) {
        global $DB;
        $data = (object) $data;
        $data->course = $this->get_courseid();
        $data->groupingid = $data->groupingid ? (int) $this->get_mappingid('grouping', $data->groupingid) : 0;
        foreach (['timeindividual', 'timeteam', 'timeappeals', 'timeclosed'] as $field) {
            $data->$field = $this->apply_date_offset($data->$field);
        }
        $data->qubaid = null;
        if (!$this->get_setting_value('userinfo')) {
            $data->phase = 0;
            $data->timegraded = 0;
        }
        $this->apply_activity_instance($DB->insert_record('teamready', $data));
    }

    /**
     * The usage everybody answers from.
     *
     * @param int $newusageid
     */
    protected function inform_new_usage_id($newusageid) {
        global $DB;
        $DB->set_field('teamready', 'qubaid', $newusageid, ['id' => $this->task->get_activityid()]);
    }

    /**
     * A question place.
     *
     * @param array $data
     */
    protected function process_teamready_slot($data) {
        global $DB;
        $new = $DB->insert_record('teamready_slots', [
            'teamreadyid' => $this->get_new_parentid('teamready'), 'slot' => $data['slot'],
        ]);
        $this->set_mapping('teamready_slot', $data['id'], $new);
    }

    /**
     * Which question is in the place. Core's version of this method works for quizzes only.
     *
     * @param array $data
     */
    public function process_question_reference($data) {
        global $DB;
        $data = (object) $data;
        $data->usingcontextid = $this->get_mappingid('context', $data->usingcontextid);
        $data->itemid = $this->get_new_parentid('teamready_slot');
        $data->questionbankentryid = $this->get_mappingid('question_bank_entry', $data->questionbankentryid)
            ?: $data->questionbankentryid;
        $DB->insert_record('question_references', $data);
    }

    /**
     * An individual test.
     *
     * @param array $data
     */
    protected function process_teamready_attempt($data) {
        global $DB;
        $data = (object) $data;
        $old = $data->id;
        $data->teamreadyid = $this->get_new_parentid('teamready');
        $data->userid = $this->get_mappingid('user', $data->userid);
        $this->set_mapping('teamready_attempt', $old, $DB->insert_record('teamready_attempts', $data));
    }

    /**
     * An answer.
     *
     * @param array $data
     */
    protected function process_teamready_response($data) {
        global $DB;
        $data = (object) $data;
        $data->attemptid = $this->get_new_parentid('teamready_attempt');
        $DB->insert_record('teamready_responses', $data);
    }

    /**
     * A team.
     *
     * @param array $data
     */
    protected function process_teamready_team($data) {
        global $DB;
        $data = (object) $data;
        $old = $data->id;
        $data->teamreadyid = $this->get_new_parentid('teamready');
        $data->groupid = (int) $this->get_mappingid('group', $data->groupid);
        $this->set_mapping('teamready_team', $old, $DB->insert_record('teamready_teams', $data));
    }

    /**
     * A team member.
     *
     * @param array $data
     */
    protected function process_teamready_member($data) {
        global $DB;
        $DB->insert_record('teamready_members', [
            'teamreadyid' => $this->get_new_parentid('teamready'),
            'teamid' => $this->get_new_parentid('teamready_team'),
            'userid' => $this->get_mappingid('user', $data['userid']),
        ]);
    }

    /**
     * A scratched option.
     *
     * @param array $data
     */
    protected function process_teamready_scratch($data) {
        global $DB;
        $data = (object) $data;
        $old = $data->id;
        $data->teamid = $this->get_new_parentid('teamready_team');
        $data->userid = (int) $this->get_mappingid('user', $data->userid);
        $this->set_mapping('teamready_scratch', $old, $DB->insert_record('teamready_scratches', $data));
    }

    /**
     * An appeal.
     *
     * @param array $data
     */
    protected function process_teamready_appeal($data) {
        global $DB;
        $data = (object) $data;
        $old = $data->id;
        $data->teamid = $this->get_new_parentid('teamready_team');
        $data->userid = (int) $this->get_mappingid('user', $data->userid);
        $data->decidedby = (int) $this->get_mappingid('user', $data->decidedby);
        $this->set_mapping('teamready_appeal', $old, $DB->insert_record('teamready_appeals', $data));
    }

    /**
     * Files of the introduction.
     */
    protected function after_execute() {
        parent::after_execute();
        $this->add_related_files('mod_teamready', 'intro', null);
    }
}
