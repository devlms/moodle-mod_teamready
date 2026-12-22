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

declare(strict_types=1);

namespace mod_teamready\completion;

use core_completion\activity_custom_completion;

/**
 * Completion rule: the individual test is handed in.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class custom_completion extends activity_custom_completion {
    /**
     * State of a rule for the user.
     *
     * @param string $rule
     * @return int
     */
    public function get_state(string $rule): int {
        global $DB;
        $this->validate_rule($rule);
        $done = $DB->record_exists_select(
            'teamready_attempts',
            'teamreadyid = ? AND userid = ? AND timefinish > 0',
            [$this->cm->instance, $this->userid]
        );
        return $done ? COMPLETION_COMPLETE : COMPLETION_INCOMPLETE;
    }

    /**
     * Rules of this activity.
     *
     * @return array
     */
    public static function get_defined_custom_rules(): array {
        return ['completionindividual'];
    }

    /**
     * What students read.
     *
     * @return array
     */
    public function get_custom_rule_descriptions(): array {
        return ['completionindividual' => get_string('completiondetail:individual', 'mod_teamready')];
    }

    /**
     * Order of the rules.
     *
     * @return array
     */
    public function get_sort_order(): array {
        return ['completionview', 'completionindividual', 'completionusegrade', 'completionpassgrade'];
    }
}
