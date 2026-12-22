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
use mod_teamready\local\card;
use mod_teamready\local\teams;

/**
 * Scratches one option on the card of the own team.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class scratch extends base {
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
            'seen' => new external_value(PARAM_INT, 'Options of this question already scratched on the screen of the student'),
        ]);
    }

    /**
     * Scratches one option on the card of the own team.
     *
     * @param int $cmid
     * @param int $slot
     * @param int $choice
     * @param int $seen
     * @return array
     */
    public static function execute(int $cmid, int $slot, int $choice, int $seen): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'slot', 'choice', 'seen'));
        $activity = self::open($params['cmid'], 'mod/teamready:attempt');
        $team = teams::require_own($activity, $USER->id);
        $done = card::scratch($activity, $team, $USER->id, $params['slot'], $params['choice'], $params['seen']);
        return get_card::state(
            $activity,
            $USER->id,
            '',
            $done ? '' : get_string('card:faster', 'mod_teamready', $params['slot'])
        );
    }

    /**
     * Return shape.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return self::card();
    }
}
