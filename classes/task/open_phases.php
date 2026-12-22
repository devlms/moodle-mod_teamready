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

namespace mod_teamready\task;

use mod_teamready\local\activity;

/**
 * Opens phases on their date, also when nobody has the page open.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class open_phases extends \core\task\scheduled_task {
    /**
     * Name for the task list.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task:openphases', 'mod_teamready');
    }

    /**
     * Looks at every activity that has a date in the past for a later phase.
     */
    public function execute(): void {
        global $DB;
        $now = time();
        $where = [];
        $params = [];
        foreach (activity::NAMES as $phase => $name) {
            if ($phase != activity::SETUP) {
                $where[] = "(phase < $phase AND time$name > 0 AND time$name <= ?)";
                $params[] = $now;
            }
        }
        foreach ($DB->get_fieldset_select('teamready', 'id', implode(' OR ', $where), $params) as $id) {
            try {
                activity::from_instance($id)->sync();
            } catch (\Throwable $e) {
                mtrace("Team readiness test $id: " . $e->getMessage());
            }
        }
    }
}
