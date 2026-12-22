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

use core_external\external_single_structure;
use core_external\external_value;
use mod_teamready\local\activity;
use mod_teamready\local\individual;
use mod_teamready\output\pages;

/**
 * Questions and own answers of the individual test.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_individual extends base {
    /**
     * Questions and own answers of the individual test.
     *
     * @param int $cmid
     * @return array
     */
    public static function execute(int $cmid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid'));
        $activity = self::open($params['cmid'], 'mod/teamready:attempt');
        $activity->require_phase(activity::INDIVIDUAL);
        $attempt = individual::get($activity, $USER->id);
        if (!$attempt) {
            throw new \moodle_exception('error:notstarted', 'mod_teamready');
        }
        return pages::test($activity, $attempt) + ['handedin' => (bool) $attempt->timefinish];
    }

    /**
     * Return shape.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'handedin' => new external_value(PARAM_BOOL, 'Whether the test was handed in'),
            'answered' => new external_value(PARAM_INT, 'Questions with an answer'),
            'count' => new external_value(PARAM_INT, 'Number of questions'),
            'questions' => self::question_list(['chosen' => new external_value(PARAM_BOOL, 'Own answer')]),
        ]);
    }
}
