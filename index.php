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
 * All team readiness tests of a course.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require(__DIR__ . '/../../config.php');

use mod_teamready\local\activity;

$course = get_course(required_param('id', PARAM_INT));
require_course_login($course);
$PAGE->set_pagelayout('incourse');
$PAGE->set_url('/mod/teamready/index.php', ['id' => $course->id]);
$title = get_string('modulenameplural', 'mod_teamready');
$PAGE->set_title(format_string($course->shortname) . ': ' . $title);
$PAGE->set_heading(format_string($course->fullname));
$PAGE->navbar->add($title);

\mod_teamready\event\course_module_instance_list_viewed::create(['context' => context_course::instance($course->id)])->trigger();

echo $OUTPUT->header();
echo $OUTPUT->heading($title);
$instances = get_all_instances_in_course('teamready', $course);
if (!$instances) {
    echo $OUTPUT->notification(get_string('index:none', 'mod_teamready'), 'info', false);
} else {
    $table = new html_table();
    $table->head = [get_string('name'), get_string('index:phase', 'mod_teamready')];
    foreach ($instances as $instance) {
        $table->data[] = [
            html_writer::link(
                new moodle_url('/mod/teamready/view.php', ['id' => $instance->coursemodule]),
                format_string($instance->name),
                $instance->visible ? [] : ['class' => 'dimmed']
            ),
            get_string('phase:' . activity::NAMES[$instance->phase], 'mod_teamready'),
        ];
    }
    echo html_writer::table($table);
}
echo $OUTPUT->footer();
