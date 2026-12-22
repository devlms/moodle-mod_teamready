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
 * Backup structure of mod_teamready.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * What goes in the backup file.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class backup_teamready_activity_structure_step extends backup_questions_activity_structure_step {
    /**
     * The structure.
     *
     * @return backup_nested_element
     */
    protected function define_structure() {
        $userinfo = $this->get_setting_value('userinfo');

        $teamready = new backup_nested_element('teamready', ['id'], [
            'name', 'intro', 'introformat', 'groupingid', 'phase', 'timeindividual', 'timeteam', 'timeappeals', 'timeclosed',
            'pointspertry', 'gradeindividual', 'gradeteam', 'completionindividual', 'qubaid', 'timegraded', 'timecreated',
            'timemodified',
        ]);
        $slots = new backup_nested_element('slots');
        $slot = new backup_nested_element('slot', ['id'], ['slot']);
        // The question engine already uses the names attempt and response inside the same file.
        $attempts = new backup_nested_element('individualtests');
        $attempt = new backup_nested_element('individualtest', ['id'], [
            'userid', 'timestart', 'timefinish', 'autofinished', 'rightcount',
        ]);
        $responses = new backup_nested_element('individualanswers');
        $response = new backup_nested_element('individualanswer', ['id'], ['slot', 'choice', 'isright']);
        $teams = new backup_nested_element('teams');
        $team = new backup_nested_element('team', ['id'], ['groupid', 'name']);
        $members = new backup_nested_element('members');
        $member = new backup_nested_element('member', ['id'], ['userid']);
        $scratches = new backup_nested_element('scratches');
        $scratch = new backup_nested_element('scratch', ['id'], ['slot', 'choice', 'isright', 'userid', 'timecreated']);
        $appeals = new backup_nested_element('appeals');
        $appeal = new backup_nested_element('appeal', ['id'], [
            'slot', 'userid', 'reason', 'status', 'reply', 'decidedby', 'timecreated', 'timedecided',
        ]);

        $teamready->add_child($slots);
        $slots->add_child($slot);
        $this->add_question_references($slot, 'mod_teamready', 'slot');
        if ($userinfo) {
            $this->add_question_usages($teamready, 'qubaid');
        }
        $teamready->add_child($attempts);
        $attempts->add_child($attempt);
        $attempt->add_child($responses);
        $responses->add_child($response);
        $teamready->add_child($teams);
        $teams->add_child($team);
        $team->add_child($members);
        $members->add_child($member);
        $team->add_child($scratches);
        $scratches->add_child($scratch);
        $team->add_child($appeals);
        $appeals->add_child($appeal);

        $teamready->set_source_table('teamready', ['id' => backup::VAR_ACTIVITYID]);
        $slot->set_source_table('teamready_slots', ['teamreadyid' => backup::VAR_PARENTID], 'slot');
        if ($userinfo) {
            $attempt->set_source_table('teamready_attempts', ['teamreadyid' => backup::VAR_PARENTID], 'id');
            $response->set_source_table('teamready_responses', ['attemptid' => backup::VAR_PARENTID], 'id');
            $team->set_source_table('teamready_teams', ['teamreadyid' => backup::VAR_PARENTID], 'id');
            $member->set_source_table('teamready_members', ['teamid' => backup::VAR_PARENTID], 'id');
            $scratch->set_source_table('teamready_scratches', ['teamid' => backup::VAR_PARENTID], 'id');
            $appeal->set_source_table('teamready_appeals', ['teamid' => backup::VAR_PARENTID], 'id');
        }

        $teamready->annotate_ids('grouping', 'groupingid');
        $attempt->annotate_ids('user', 'userid');
        $team->annotate_ids('group', 'groupid');
        $member->annotate_ids('user', 'userid');
        $scratch->annotate_ids('user', 'userid');
        $appeal->annotate_ids('user', 'userid');
        $appeal->annotate_ids('user', 'decidedby');
        $teamready->annotate_files('mod_teamready', 'intro', null);

        return $this->prepare_activity_structure($teamready);
    }
}
