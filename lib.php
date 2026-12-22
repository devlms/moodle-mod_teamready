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
 * Functions Moodle calls for mod_teamready.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

use mod_teamready\local\activity;
use mod_teamready\local\results;
use mod_teamready\local\scoring;

/**
 * What the activity supports.
 *
 * @param string $feature
 * @return bool|string|null
 */
function teamready_supports($feature) {
    return match ($feature) {
        FEATURE_GROUPS => true,
        FEATURE_GROUPINGS => false,
        FEATURE_MOD_INTRO => true,
        FEATURE_SHOW_DESCRIPTION => true,
        FEATURE_COMPLETION_TRACKS_VIEWS => true,
        FEATURE_COMPLETION_HAS_RULES => true,
        FEATURE_GRADE_HAS_GRADE => true,
        FEATURE_BACKUP_MOODLE2 => true,
        FEATURE_USES_QUESTIONS => true,
        FEATURE_MOD_PURPOSE => MOD_PURPOSE_ASSESSMENT,
        default => null,
    };
}

/**
 * Creates an activity.
 *
 * @param stdClass $data
 * @param mod_teamready_mod_form|null $mform
 * @return int
 */
function teamready_add_instance($data, $mform = null) {
    global $DB;
    $data->timecreated = $data->timemodified = time();
    $data->phase = activity::SETUP;
    $data->id = $DB->insert_record('teamready', $data);
    teamready_grade_item_update($data);
    return $data->id;
}

/**
 * Saves changed settings.
 *
 * @param stdClass $data
 * @param mod_teamready_mod_form|null $mform
 * @return bool
 */
function teamready_update_instance($data, $mform = null) {
    global $DB;
    $data->id = $data->instance;
    $data->timemodified = time();
    // These belong to the running test, never to the form.
    unset($data->phase, $data->qubaid, $data->timegraded);
    $DB->update_record('teamready', $data);
    $record = $DB->get_record('teamready', ['id' => $data->id], '*', MUST_EXIST);
    teamready_grade_item_update($record);
    if ($record->timegraded) {
        teamready_update_grades($record);
    }
    return true;
}

/**
 * Deletes an activity and everything in it.
 *
 * @param int $id
 * @return bool
 */
function teamready_delete_instance($id) {
    global $CFG, $DB;
    require_once($CFG->dirroot . '/question/engine/lib.php');
    $record = $DB->get_record('teamready', ['id' => $id]);
    if (!$record) {
        return false;
    }
    teamready_delete_userdata($id);
    if ($record->qubaid) {
        question_engine::delete_questions_usage_by_activity($record->qubaid);
    }
    $cm = get_coursemodule_from_instance('teamready', $id);
    if ($cm) {
        $DB->delete_records('question_references', [
            'usingcontextid' => context_module::instance($cm->id)->id,
            'component' => 'mod_teamready',
            'questionarea' => 'slot',
        ]);
    }
    $DB->delete_records('teamready_slots', ['teamreadyid' => $id]);
    grade_update('mod/teamready', $record->course, 'mod', 'teamready', $id, results::ITEM_INDIVIDUAL, null, ['deleted' => 1]);
    grade_update('mod/teamready', $record->course, 'mod', 'teamready', $id, results::ITEM_TEAM, null, ['deleted' => 1]);
    $DB->delete_records('teamready', ['id' => $id]);
    return true;
}

/**
 * Deletes tests, cards and appeals of one activity.
 *
 * @param int $id
 */
function teamready_delete_userdata(int $id): void {
    global $DB;
    $teams = 'teamid IN (SELECT id FROM {teamready_teams} WHERE teamreadyid = ?)';
    $DB->delete_records_select('teamready_appeals', $teams, [$id]);
    $DB->delete_records_select('teamready_scratches', $teams, [$id]);
    $DB->delete_records('teamready_members', ['teamreadyid' => $id]);
    $DB->delete_records('teamready_teams', ['teamreadyid' => $id]);
    $attempts = 'attemptid IN (SELECT id FROM {teamready_attempts} WHERE teamreadyid = ?)';
    $DB->delete_records_select('teamready_responses', $attempts, [$id]);
    $DB->delete_records('teamready_attempts', ['teamreadyid' => $id]);
}

/**
 * Data the course page keeps for each activity.
 *
 * @param stdClass $coursemodule
 * @return cached_cm_info|false
 */
function teamready_get_coursemodule_info($coursemodule) {
    global $DB;
    $record = $DB->get_record('teamready', ['id' => $coursemodule->instance]);
    if (!$record) {
        return false;
    }
    $info = new cached_cm_info();
    $info->name = $record->name;
    if ($coursemodule->showdescription) {
        $info->content = format_module_intro('teamready', $record, $coursemodule->id, false);
    }
    if ($coursemodule->completion == COMPLETION_TRACKING_AUTOMATIC) {
        $info->customdata['customcompletionrules']['completionindividual'] = $record->completionindividual;
    }
    foreach (['individual', 'team', 'appeals', 'closed'] as $phase) {
        $info->customdata["time$phase"] = $record->{"time$phase"};
    }
    return $info;
}

/**
 * Creates or updates both grade items.
 *
 * @param stdClass $record
 * @param array|stdClass|string|null $individual Grades of the individual test, or 'reset'.
 * @param array|stdClass|string|null $team Grades of the team test, or 'reset'.
 */
function teamready_grade_item_update($record, $individual = null, $team = null) {
    global $CFG;
    require_once($CFG->libdir . '/gradelib.php');
    foreach (
        [
            [results::ITEM_INDIVIDUAL, 'individual', $record->gradeindividual, $individual],
            [results::ITEM_TEAM, 'team', $record->gradeteam, $team],
        ] as [$number, $name, $max, $grades]
    ) {
        $item = [
            'itemname' => get_string("gradeitem:$name", 'mod_teamready', $record->name),
            'gradetype' => $max > 0 ? GRADE_TYPE_VALUE : GRADE_TYPE_NONE,
        ];
        if ($max > 0) {
            $item += ['grademax' => $max, 'grademin' => 0];
        }
        if ($grades === 'reset') {
            $item['reset'] = true;
            $grades = null;
        }
        grade_update('mod/teamready', $record->course, 'mod', 'teamready', $record->id, $number, $grades, $item);
    }
}

/**
 * Sends grades to the gradebook. Nothing is sent before the activity closed for the first time.
 *
 * @param stdClass $record
 * @param int $userid 0 is everyone.
 * @param bool $nullifnone Send an empty grade for a user who has none.
 */
function teamready_update_grades($record, $userid = 0, $nullifnone = true) {
    global $DB;
    $record = $DB->get_record('teamready', ['id' => $record->id], '*', MUST_EXIST);
    if (!$record->timegraded) {
        teamready_grade_item_update($record);
        return;
    }
    $sets = [];
    foreach ([results::ITEM_INDIVIDUAL, results::ITEM_TEAM] as $item) {
        $grades = results::grades($record, $item, $userid);
        if (!$grades && $userid && $nullifnone) {
            $grades = [$userid => (object) ['userid' => $userid, 'rawgrade' => null]];
        }
        $sets[] = $grades ?: null;
    }
    teamready_grade_item_update($record, ...$sets);
}

/**
 * Empties the grades of a course on course reset.
 *
 * @param int $courseid
 * @param string $type
 */
function teamready_reset_gradebook($courseid, $type = '') {
    global $DB;
    foreach ($DB->get_records('teamready', ['course' => $courseid]) as $record) {
        teamready_grade_item_update($record, 'reset', 'reset');
    }
}

/**
 * Choices on the course reset page.
 *
 * @param MoodleQuickForm $mform
 */
function teamready_reset_course_form_definition(&$mform) {
    $mform->addElement('header', 'teamreadyheader', get_string('modulenameplural', 'mod_teamready'));
    $mform->addElement('advcheckbox', 'reset_teamready', get_string('reset:all', 'mod_teamready'));
}

/**
 * Default choices on the course reset page.
 *
 * @param stdClass $course
 * @return array
 */
function teamready_reset_course_form_defaults($course) {
    return ['reset_teamready' => 1];
}

/**
 * Resets the activities of a course: back to the start, questions kept.
 *
 * @param stdClass $data
 * @return array
 */
function teamready_reset_userdata($data) {
    global $CFG, $DB;
    $status = [];
    $component = get_string('modulenameplural', 'mod_teamready');
    if (!empty($data->reset_teamready)) {
        require_once($CFG->dirroot . '/question/engine/lib.php');
        foreach ($DB->get_records('teamready', ['course' => $data->courseid]) as $record) {
            teamready_delete_userdata($record->id);
            if ($record->qubaid) {
                question_engine::delete_questions_usage_by_activity($record->qubaid);
            }
            $DB->update_record('teamready', [
                'id' => $record->id, 'phase' => activity::SETUP, 'qubaid' => null, 'timegraded' => 0,
            ]);
        }
        if (empty($data->reset_gradebook_grades)) {
            teamready_reset_gradebook($data->courseid);
        }
        $status[] = ['component' => $component, 'item' => get_string('reset:all', 'mod_teamready'), 'error' => false];
    }
    if ($data->timeshift) {
        shift_course_mod_dates(
            'teamready',
            ['timeindividual', 'timeteam', 'timeappeals', 'timeclosed'],
            $data->timeshift,
            $data->courseid
        );
        $status[] = ['component' => $component, 'item' => get_string('date'), 'error' => false];
    }
    return $status;
}

/**
 * Question capabilities also matter inside this activity.
 *
 * @return string[]
 */
function teamready_get_extra_capabilities() {
    global $CFG;
    require_once($CFG->libdir . '/questionlib.php');
    return question_get_all_capabilities();
}

/**
 * Menu of the activity.
 *
 * @param settings_navigation $settings
 * @param navigation_node $node
 */
function teamready_extend_settings_navigation(settings_navigation $settings, navigation_node $node) {
    $cm = $settings->get_page()->cm;
    if (!$cm) {
        return;
    }
    $context = context_module::instance($cm->id);
    $pages = [];
    if (has_capability('mod/teamready:manage', $context)) {
        $pages += ['questions' => 'nav:questions', 'teams' => 'nav:teams'];
    }
    if (has_capability('mod/teamready:decideappeals', $context)) {
        $pages += ['appeals' => 'nav:appeals'];
    }
    if (has_capability('mod/teamready:viewreports', $context)) {
        $pages += ['results' => 'nav:results'];
    }
    $before = $node->get_children_key_list()[0] ?? null;
    foreach ($pages as $page => $string) {
        $node->add_node(navigation_node::create(
            get_string($string, 'mod_teamready'),
            new moodle_url("/mod/teamready/$page.php", ['id' => $cm->id]),
            navigation_node::TYPE_SETTING,
            null,
            "mod_teamready_$page"
        ), $before);
    }
}

/**
 * Serves pictures in questions, to people who can see the questions now.
 *
 * @param stdClass $course
 * @param context $context Context of the question bank the file is in.
 * @param string $component
 * @param string $filearea
 * @param int $qubaid
 * @param int $slot
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return void
 */
function mod_teamready_question_pluginfile(
    $course,
    $context,
    $component,
    $filearea,
    $qubaid,
    $slot,
    $args,
    $forcedownload,
    array $options = []
) {
    global $CFG, $DB, $USER;
    require_once($CFG->dirroot . '/question/engine/lib.php');

    $record = $DB->get_record('teamready', ['qubaid' => $qubaid]);
    if (!$record) {
        send_file_not_found();
    }
    [$course, $cm] = get_course_and_cm_from_instance($record->id, 'teamready');
    require_login($course, false, $cm);
    $module = context_module::instance($cm->id);
    $teacher = has_capability('mod/teamready:viewreports', $module);
    // A student sees the questions only after starting the individual test, or once the team test is open.
    $student = has_capability('mod/teamready:attempt', $module) && ($record->phase >= activity::TEAM
        || $DB->record_exists('teamready_attempts', ['teamreadyid' => $record->id, 'userid' => $USER->id]));
    // Feedback files would tell which option is right.
    if ((!$teacher && !$student) || !in_array($filearea, ['questiontext', 'answer'])) {
        send_file_not_found();
    }
    $usage = question_engine::load_questions_usage_by_activity($qubaid);
    if (!$usage->check_file_access($slot, new question_display_options(), $component, $filearea, $args, $forcedownload)) {
        send_file_not_found();
    }
    $path = "/$context->id/$component/$filearea/" . implode('/', $args);
    $file = get_file_storage()->get_file_by_hash(sha1($path));
    if (!$file || $file->is_directory()) {
        send_file_not_found();
    }
    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Checks the points setting. Used by the form.
 *
 * @param string $value
 * @return bool
 */
function teamready_points_valid(string $value): bool {
    return scoring::parse($value) !== null;
}

/**
 * Logs that the activity was opened and marks it viewed for completion.
 *
 * @param activity $activity
 */
function teamready_view(activity $activity): void {
    global $CFG;
    require_once($CFG->libdir . '/completionlib.php');
    $event = \mod_teamready\event\course_module_viewed::create([
        'objectid' => $activity->record->id, 'context' => $activity->context,
    ]);
    $event->add_record_snapshot('course', $activity->course);
    $event->trigger();
    (new completion_info($activity->course))->set_module_viewed($activity->cm);
}
