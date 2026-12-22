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
 * Settings form of mod_teamready.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

require_once($CFG->dirroot . '/course/moodleform_mod.php');
require_once($CFG->dirroot . '/mod/teamready/lib.php');

/**
 * Settings form.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class mod_teamready_mod_form extends moodleform_mod {
    /** @var string[] Phases with a date, in order. */
    private const DATES = ['timeindividual', 'timeteam', 'timeappeals', 'timeclosed'];

    /**
     * Fields.
     */
    public function definition() {
        global $COURSE, $DB;
        $mform = $this->_form;

        $mform->addElement('header', 'general', get_string('general', 'form'));
        $mform->addElement('text', 'name', get_string('name'), ['size' => 64]);
        $mform->setType('name', PARAM_TEXT);
        $mform->addRule('name', null, 'required', null, 'client');
        $mform->addRule('name', get_string('maximumchars', '', 255), 'maxlength', 255, 'client');
        $this->standard_intro_elements();

        $mform->addElement('header', 'teamsheader', get_string('form:teams', 'mod_teamready'));
        $mform->setExpanded('teamsheader');
        $groupings = [0 => get_string('form:allgroups', 'mod_teamready')];
        foreach (groups_get_all_groupings($COURSE->id) as $grouping) {
            $groupings[$grouping->id] = format_string($grouping->name);
        }
        $mform->addElement('select', 'groupingid', get_string('form:grouping', 'mod_teamready'), $groupings);
        $mform->addHelpButton('groupingid', 'form:grouping', 'mod_teamready');

        $mform->addElement('header', 'pointsheader', get_string('form:points', 'mod_teamready'));
        $mform->addElement('text', 'pointspertry', get_string('form:pointspertry', 'mod_teamready'), ['size' => 20]);
        $mform->setType('pointspertry', PARAM_TEXT);
        $mform->setDefault('pointspertry', '4,2,1,0');
        $mform->addHelpButton('pointspertry', 'form:pointspertry', 'mod_teamready');
        foreach (['gradeindividual', 'gradeteam'] as $field) {
            $mform->addElement('text', $field, get_string("form:$field", 'mod_teamready'), ['size' => 5]);
            $mform->setType($field, PARAM_INT);
            $mform->setDefault($field, 100);
            $mform->addHelpButton($field, "form:$field", 'mod_teamready');
        }

        $mform->addElement('header', 'datesheader', get_string('form:dates', 'mod_teamready'));
        $mform->addElement('static', 'datesintro', '', get_string('form:datesintro', 'mod_teamready'));
        foreach (self::DATES as $field) {
            $mform->addElement('date_time_selector', $field, get_string("form:$field", 'mod_teamready'), ['optional' => true]);
        }

        // Once a team has scratched, new points would change what teams were told, and new teams are no longer possible.
        if ($this->_instance) {
            $phase = (int) $DB->get_field('teamready', 'phase', ['id' => $this->_instance]);
            if ($phase >= \mod_teamready\local\activity::TEAM) {
                $mform->hardFreeze(['groupingid', 'pointspertry']);
            }
        }

        $this->standard_coursemodule_elements();
        $this->add_action_buttons();
    }

    /**
     * Own completion rule.
     *
     * @return string[]
     */
    public function add_completion_rules() {
        $name = 'completionindividual' . $this->get_suffix();
        $this->_form->addElement('checkbox', $name, '', get_string('completionindividual', 'mod_teamready'));
        return [$name];
    }

    /**
     * Whether the own rule is on.
     *
     * @param array $data
     * @return bool
     */
    public function completion_rule_enabled($data) {
        return !empty($data['completionindividual' . $this->get_suffix()]);
    }

    /**
     * An unticked box sends nothing; save it as off.
     *
     * @param stdClass $data
     */
    public function data_postprocessing($data) {
        parent::data_postprocessing($data);
        $name = 'completionindividual' . $this->get_suffix();
        if (!empty($data->completionunlocked)) {
            $auto = ($data->{'completion' . $this->get_suffix()} ?? 0) == COMPLETION_TRACKING_AUTOMATIC;
            $data->$name = $auto && !empty($data->$name) ? 1 : 0;
        }
    }

    /**
     * Checks what was typed.
     *
     * @param array $data
     * @param array $files
     * @return array
     */
    public function validation($data, $files) {
        $errors = parent::validation($data, $files);
        if (isset($data['pointspertry']) && !teamready_points_valid($data['pointspertry'])) {
            $errors['pointspertry'] = get_string('error:points', 'mod_teamready');
        }
        foreach (['gradeindividual', 'gradeteam'] as $field) {
            if ($data[$field] < 0 || $data[$field] > 10000) {
                $errors[$field] = get_string('error:grade', 'mod_teamready');
            }
        }
        $last = 0;
        foreach (self::DATES as $field) {
            if (!empty($data[$field])) {
                if ($data[$field] <= $last) {
                    $errors[$field] = get_string('error:dates', 'mod_teamready');
                }
                $last = $data[$field];
            }
        }
        return $errors;
    }
}
