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

use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_teamready\output\pages;

/**
 * The current phase, and progress for teachers.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_status extends base {
    /**
     * The current phase, and progress for teachers.
     *
     * @param int $cmid
     * @return array
     */
    public static function execute(int $cmid): array {
        global $USER;
        $params = self::validate_parameters(self::execute_parameters(), compact('cmid'));
        $activity = self::open($params['cmid'], 'mod/teamready:view');
        $teacher = has_capability('mod/teamready:viewreports', $activity->context);
        $out = ['phase' => $activity->phase(), 'teacher' => $teacher];
        if ($teacher) {
            $out['progress'] = pages::progress($activity, $USER->id);
        }
        return $out;
    }

    /**
     * Return shape.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'phase' => new external_value(PARAM_INT, '0 not started, 1 individual, 2 team, 3 appeals, 4 closed'),
            'teacher' => new external_value(PARAM_BOOL, 'Whether progress is included'),
            'progress' => new external_single_structure([
                'summary' => new external_value(PARAM_TEXT, 'One sentence'),
                'hasteams' => new external_value(PARAM_BOOL, 'Whether there is any team'),
                'showcard' => new external_value(PARAM_BOOL, 'Whether teams have a card'),
                'nogroup' => new external_value(PARAM_BOOL, 'The teacher sees only own groups and has none'),
                'teams' => new external_multiple_structure(new external_single_structure([
                    'teamid' => new external_value(PARAM_INT, 'Team id, 0 before the team test'),
                    'groupid' => new external_value(PARAM_INT, 'Group id'),
                    'name' => new external_value(PARAM_RAW, 'Team name'),
                    'members' => new external_value(PARAM_INT, 'Students in the team'),
                    'started' => new external_value(PARAM_INT, 'Students who started the individual test'),
                    'finished' => new external_value(PARAM_TEXT, 'Students who handed in, such as 3 of 5'),
                    'solved' => new external_value(PARAM_TEXT, 'Right answers found, such as 4 of 10'),
                    'solvedpercent' => new external_value(PARAM_INT, 'The same in percent'),
                    'points' => new external_value(PARAM_TEXT, 'Points, such as 12 of 40'),
                ])),
            ], 'Progress, for teachers', VALUE_OPTIONAL),
        ]);
    }
}
