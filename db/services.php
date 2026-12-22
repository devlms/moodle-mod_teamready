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
 * Web services of mod_teamready.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$functions = [];
foreach (
    [
        'view' => ['Log that the activity was opened.', 'write', 'mod/teamready:view'],
        'get_status' => ['Get the current phase and, for teachers, the progress of each team.', 'read', 'mod/teamready:view'],
        'start_individual' => ['Start the individual test.', 'write', 'mod/teamready:attempt'],
        'get_individual' => ['Get the questions and own answers of the individual test.', 'read', 'mod/teamready:attempt'],
        'save_answer' => ['Save one answer of the individual test.', 'write', 'mod/teamready:attempt'],
        'finish_individual' => ['Hand in the individual test.', 'write', 'mod/teamready:attempt'],
        'get_card' => ['Get the scratch card of the own team.', 'read', 'mod/teamready:attempt'],
        'scratch' => ['Scratch one option on the card of the own team.', 'write', 'mod/teamready:attempt'],
        'submit_appeal' => ['Send or change the appeal of the own team for one question.', 'write', 'mod/teamready:attempt'],
    ] as $name => [$description, $type, $capability]
) {
    $functions["mod_teamready_$name"] = [
        'classname' => "mod_teamready\\external\\$name",
        'description' => $description,
        'type' => $type,
        'ajax' => true,
        'capabilities' => $capability,
        'services' => [MOODLE_OFFICIAL_MOBILE_SERVICE],
    ];
}
