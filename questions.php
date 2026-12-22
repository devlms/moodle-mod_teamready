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
 * Picking the questions of a test.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_teamready\local\activity;
use mod_teamready\local\questions;
use mod_teamready\output\pages;

$id = required_param('id', PARAM_INT);
$category = optional_param('category', 0, PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$activity = activity::from_cmid($id);
require_login($activity->course, false, $activity->cm);
require_capability('mod/teamready:manage', $activity->context);
$activity->sync();

$url = new moodle_url('/mod/teamready/questions.php', ['id' => $activity->cm->id]);
$PAGE->set_url($url);

if ($action !== '' && confirm_sesskey()) {
    if ($category) {
        $url->param('category', $category);
    }
    $message = '';
    $slot = optional_param('slot', 0, PARAM_INT);
    if ($action === 'add') {
        $added = questions::add($activity, optional_param_array('question', [], PARAM_INT));
        $message = get_string($added == 1 ? 'questions:added1' : 'questions:added', 'mod_teamready', $added);
    } else if ($action === 'remove') {
        questions::remove($activity, $slot);
    } else if ($action === 'up' || $action === 'down') {
        questions::shift($activity, $slot, $action === 'up' ? -1 : 1);
    } else if ($action === 'latest') {
        questions::use_latest($activity, $slot);
    }
    redirect($url, $message, null, \core\output\notification::NOTIFY_SUCCESS);
}

$title = get_string('nav:questions', 'mod_teamready');
$PAGE->set_title(format_string($activity->record->name) . ': ' . $title);
$PAGE->set_heading(format_string($activity->course->fullname));
$PAGE->add_body_class('limitedwidth');
$PAGE->activityheader->set_attrs(['description' => '', 'hidecompletion' => true]);

echo $OUTPUT->header();
echo $OUTPUT->heading($title, 3);
echo $OUTPUT->render_from_template('mod_teamready/questions', pages::questions($activity, $category));
echo $OUTPUT->footer();
