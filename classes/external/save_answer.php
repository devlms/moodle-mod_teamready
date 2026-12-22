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

namespace mod_teamready\external;

use core_external\external_function_parameters;
use core_external\external_single_structure;
use core_external\external_value;
use mod_teamready\local\individual;

/**
 * Saves one answer of the individual test.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class save_answer extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'slot' => new external_value(PARAM_INT, 'Number of the question'),
            'choice' => new external_value(PARAM_INT, 'Position of the option'),
        ]);
    }

    /**
     * Saves one answer of the individual test.
     *
     * @param int $cmid
     * @param int $slot
     * @param int $choice
     * @return array
     */
    public static function execute(int $cmid, int $slot, int $choice): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'slot', 'choice'));
        $activity = self::open($params['cmid'], 'mod/teamready:attempt');
        individual::save($activity, $USER->id, $params['slot'], $params['choice']);
        $attempt = individual::get($activity, $USER->id);
        return ['answered' => count(individual::responses($attempt->id))];
    }

    /**
     * Return shape.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'answered' => new external_value(PARAM_INT, 'Questions with an answer'),
        ]);
    }
}
