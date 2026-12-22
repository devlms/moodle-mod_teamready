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

use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;
use mod_teamready\local\activity;

/**
 * What the web services share: access checks and return shapes.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
abstract class base extends external_api {
    /**
     * Loads the activity and checks access.
     *
     * @param int $cmid
     * @param string $capability
     * @return activity
     */
    protected static function open(int $cmid, string $capability): activity {
        $activity = activity::from_cmid($cmid);
        self::validate_context($activity->context);
        require_capability($capability, $activity->context);
        $activity->sync();
        return $activity;
    }

    /**
     * The course module id every service takes.
     *
     * @return external_value
     */
    protected static function cmid(): external_value {
        return new external_value(PARAM_INT, 'Course module id');
    }

    /**
     * Parameters: only the course module id.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters(['cmid' => self::cmid()]);
    }

    /**
     * Shape of a question. Extra fields are added to the option and the question.
     *
     * @param external_value[] $option
     * @param external_value[] $question
     * @return external_multiple_structure
     */
    protected static function question_list(array $option, array $question = []): external_multiple_structure {
        return new external_multiple_structure(new external_single_structure([
            'slot' => new external_value(PARAM_INT, 'Number of the question'),
            'text' => new external_value(PARAM_RAW, 'Question text, HTML'),
            'options' => new external_multiple_structure(new external_single_structure([
                'choice' => new external_value(PARAM_INT, 'Position of the option, from 0'),
                'letter' => new external_value(PARAM_TEXT, 'Letter of the option'),
                'text' => new external_value(PARAM_RAW, 'Option text, HTML'),
                'slot' => new external_value(PARAM_INT, 'Number of the question'),
            ] + $option)),
        ] + $question));
    }

    /**
     * Shape of a service that only says it worked.
     *
     * @return external_single_structure
     */
    protected static function done(): external_single_structure {
        return new external_single_structure(['done' => new external_value(PARAM_BOOL, 'Always true')]);
    }

    /**
     * Shape of the scratch card.
     *
     * @return external_single_structure
     */
    protected static function card(): external_single_structure {
        return new external_single_structure([
            'changed' => new external_value(PARAM_BOOL, 'False when the version sent is still right; card is left out then'),
            'running' => new external_value(PARAM_BOOL, 'Whether the team test is still open'),
            'message' => new external_value(PARAM_TEXT, 'Something the student should read, or empty'),
            'card' => new external_single_structure([
                'teamid' => new external_value(PARAM_INT, 'Team id'),
                'team' => new external_value(PARAM_RAW, 'Team name'),
                'solved' => new external_value(PARAM_INT, 'Right answers found'),
                'count' => new external_value(PARAM_INT, 'Number of questions'),
                'points' => new external_value(PARAM_TEXT, 'Points so far'),
                'full' => new external_value(PARAM_TEXT, 'Points possible'),
                'over' => new external_value(PARAM_BOOL, 'Whether the team test is over'),
                'version' => new external_value(PARAM_ALPHANUMEXT, 'Changes when the card does'),
                'questions' => self::question_list([
                    'mine' => new external_value(PARAM_BOOL, 'Own choice in the individual test'),
                    'scratched' => new external_value(PARAM_BOOL, 'Already scratched'),
                    'right' => new external_value(PARAM_BOOL, 'The right option; true only once it is known to the team'),
                    'wrong' => new external_value(PARAM_BOOL, 'Scratched and wrong'),
                    'by' => new external_value(PARAM_RAW, 'Who scratched it'),
                    'open' => new external_value(PARAM_BOOL, 'Can be scratched'),
                    'next' => new external_value(PARAM_TEXT, 'Points for a right answer now'),
                ], [
                    'tries' => new external_value(PARAM_INT, 'Options scratched'),
                    'solved' => new external_value(PARAM_BOOL, 'Right answer found'),
                    'closed' => new external_value(PARAM_BOOL, 'Nothing left to scratch'),
                    'accepted' => new external_value(PARAM_BOOL, 'An appeal was accepted'),
                    'points' => new external_value(PARAM_TEXT, 'Points of this question'),
                    'full' => new external_value(PARAM_TEXT, 'Points possible for this question'),
                    'next' => new external_value(PARAM_TEXT, 'Points for a right answer now'),
                ]),
            ], 'The card', VALUE_OPTIONAL),
        ]);
    }
}
