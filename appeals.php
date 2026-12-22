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
 * Deciding the appeals of teams.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_teamready\local\activity;
use mod_teamready\local\appeals;
use mod_teamready\output\pages;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$activity = activity::from_cmid($id);
require_login($activity->course, false, $activity->cm);
require_capability('mod/teamready:decideappeals', $activity->context);
$activity->sync();

$url = new moodle_url('/mod/teamready/appeals.php', ['id' => $activity->cm->id]);
$PAGE->set_url($url);

if (in_array($action, ['accept', 'refuse']) && confirm_sesskey()) {
    appeals::decide(
        $activity,
        required_param('appeal', PARAM_INT),
        $USER->id,
        $action === 'accept',
        optional_param('reply', '', PARAM_TEXT)
    );
    redirect($url, get_string('appeals:saved', 'mod_teamready'), null, \core\output\notification::NOTIFY_SUCCESS);
}

$title = get_string('nav:appeals', 'mod_teamready');
$PAGE->set_title(format_string($activity->record->name) . ': ' . $title);
$PAGE->set_heading(format_string($activity->course->fullname));
$PAGE->add_body_class('limitedwidth');
$PAGE->activityheader->set_attrs(['description' => '', 'hidecompletion' => true]);

echo $OUTPUT->header();
echo $OUTPUT->heading($title, 3);
echo $OUTPUT->render_from_template('mod_teamready/appeals', pages::appeals($activity, $USER->id));
echo $OUTPUT->footer();
