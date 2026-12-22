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
 * The teams of a test, and spreading students over new ones.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_teamready\local\activity;
use mod_teamready\local\teams;
use mod_teamready\output\pages;

$id = required_param('id', PARAM_INT);
$action = optional_param('action', '', PARAM_ALPHA);

$activity = activity::from_cmid($id);
require_login($activity->course, false, $activity->cm);
require_capability('mod/teamready:manage', $activity->context);
$activity->sync();

$url = new moodle_url('/mod/teamready/teams.php', ['id' => $activity->cm->id]);
$PAGE->set_url($url);

if ($action !== '' && confirm_sesskey()) {
    $message = '';
    $type = \core\output\notification::NOTIFY_SUCCESS;
    try {
        if ($action === 'spread') {
            require_capability('moodle/course:managegroups', $activity->context);
            $made = teams::spread($activity, required_param('number', PARAM_INT));
            $message = get_string($made == 1 ? 'teams:made1' : 'teams:made', 'mod_teamready', $made);
        } else if ($action === 'follow') {
            $moved = teams::follow_groups($activity);
            $message = get_string($moved == 1 ? 'teams:followed1' : 'teams:followed', 'mod_teamready', $moved);
        }
    } catch (moodle_exception $e) {
        if ($e->module !== 'mod_teamready') {
            throw $e;
        }
        $message = $e->getMessage();
        $type = \core\output\notification::NOTIFY_WARNING;
    }
    redirect($url, $message, null, $type);
}

$title = get_string('nav:teams', 'mod_teamready');
$PAGE->set_title(format_string($activity->record->name) . ': ' . $title);
$PAGE->set_heading(format_string($activity->course->fullname));
$PAGE->add_body_class('limitedwidth');
$PAGE->activityheader->set_attrs(['description' => '', 'hidecompletion' => true]);

echo $OUTPUT->header();
echo $OUTPUT->heading($title, 3);
echo $OUTPUT->render_from_template('mod_teamready/teams', pages::teams($activity, $OUTPUT));
echo $OUTPUT->footer();
