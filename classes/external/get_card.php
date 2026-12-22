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
use mod_teamready\local\activity;
use mod_teamready\local\card;
use mod_teamready\local\teams;

/**
 * The scratch card of the own team.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_card extends base {
    /**
     * Parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'cmid' => self::cmid(),
            'version' => new external_value(PARAM_ALPHANUMEXT, 'Version the browser already has', VALUE_DEFAULT, ''),
        ]);
    }

    /**
     * The scratch card of the own team.
     *
     * @param int $cmid
     * @param string $version
     * @return array
     */
    public static function execute(int $cmid, string $version = ''): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid', 'version'));
        $activity = self::open($params['cmid'], 'mod/teamready:attempt');
        return self::state($activity, $USER->id, $params['version'], '');
    }

    /**
     * The card, unless the browser has it already.
     *
     * @param activity $activity
     * @param int $userid
     * @param string $version
     * @param string $message
     * @return array
     */
    public static function state(activity $activity, int $userid, string $version, string $message): array {
        if ($activity->phase() < activity::TEAM) {
            throw new \moodle_exception('error:notnow', 'mod_teamready');
        }
        $team = teams::require_own($activity, $userid);
        $out = ['running' => $activity->phase() == activity::TEAM, 'message' => $message, 'changed' => false];
        if ($version !== card::version($activity, $team->id)) {
            $out['changed'] = true;
            $out['card'] = card::export($activity, $team, $userid);
        }
        return $out;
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
