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
 * The activity: a student's test, card and appeals, or a teacher's control page.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_teamready\local\activity;
use mod_teamready\local\appeals;
use mod_teamready\local\individual;
use mod_teamready\local\teams;
use mod_teamready\output\pages;

$id = optional_param('id', 0, PARAM_INT);
$t = optional_param('t', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$activity = $id ? activity::from_cmid($id) : activity::from_instance($t);
require_login($activity->course, true, $activity->cm);
require_capability('mod/teamready:view', $activity->context);

$url = new moodle_url('/mod/teamready/view.php', ['id' => $activity->cm->id]);
$PAGE->set_url($url);
$activity->sync();

if ($action !== '' && confirm_sesskey()) {
    $message = null;
    try {
        if ($action === 'phase') {
            require_capability('mod/teamready:manage', $activity->context);
            $activity->set_phase(required_param('to', PARAM_INT));
        } else {
            require_capability('mod/teamready:attempt', $activity->context);
            if ($action === 'start') {
                individual::start($activity, $USER->id);
            } else if ($action === 'finish' || $action === 'save') {
                foreach (\mod_teamready\local\questions::display($activity) as $slot => $question) {
                    $choice = optional_param("answer_$slot", -1, PARAM_INT);
                    if ($choice >= 0) {
                        individual::save($activity, $USER->id, $slot, $choice);
                    }
                }
                if ($action === 'finish') {
                    individual::finish($activity, $USER->id);
                }
            } else if ($action === 'appeal') {
                $slot = required_param('slot', PARAM_INT);
                appeals::submit(
                    $activity,
                    teams::require_own($activity, $USER->id),
                    $USER->id,
                    $slot,
                    required_param('reason', PARAM_TEXT)
                );
                $url->set_anchor("mod-teamready-q$slot");
                $message = get_string('appeal:saved', 'mod_teamready');
            }
        }
    } catch (moodle_exception $e) {
        if ($e->module !== 'mod_teamready') {
            throw $e;
        }
        // The phase moved on, or a team mate was faster: say so on the page as it is now.
        redirect($url, $e->getMessage(), null, \core\output\notification::NOTIFY_WARNING);
    }
    redirect($url, $message ?? '', null, \core\output\notification::NOTIFY_SUCCESS);
}

teamready_view($activity);

$PAGE->set_title(format_string($activity->course->shortname) . ': ' . format_string($activity->record->name));
$PAGE->set_heading(format_string($activity->course->fullname));
$PAGE->add_body_class('limitedwidth');

$teacher = has_capability('mod/teamready:viewreports', $activity->context);
$student = !$teacher && has_capability('mod/teamready:attempt', $activity->context);

echo $OUTPUT->header();
if ($teacher) {
    echo $OUTPUT->render_from_template('mod_teamready/teacher', pages::teacher($activity, $USER->id));
    $PAGE->requires->js_call_amd('mod_teamready/watch', 'init', [$activity->cm->id, $activity->phase(), true]);
} else if ($student) {
    $data = pages::student($activity, $USER->id);
    echo $OUTPUT->render_from_template('mod_teamready/student', $data);
    if ($activity->phase() == activity::TEAM && isset($data['card'])) {
        $PAGE->requires->js_call_amd('mod_teamready/card', 'init', [$activity->cm->id]);
    } else if ($activity->phase() < activity::APPEALS) {
        if (isset($data['test'])) {
            $PAGE->requires->js_call_amd('mod_teamready/answers', 'init', [$activity->cm->id]);
        }
        $PAGE->requires->js_call_amd('mod_teamready/watch', 'init', [$activity->cm->id, $activity->phase(), false]);
    }
} else {
    echo $OUTPUT->notification(get_string('student:cannot', 'mod_teamready'), 'info', false);
}
echo $OUTPUT->footer();
