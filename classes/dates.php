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

namespace mod_teamready;

use core\activity_dates;
use mod_teamready\local\activity;

/**
 * Dates shown on the course page and at the top of the activity.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class dates extends activity_dates {
    /**
     * Phases that open by themselves.
     *
     * @return array
     */
    protected function get_dates(): array {
        $dates = [];
        foreach (activity::NAMES as $phase => $name) {
            $time = (int) ($this->cm->customdata["time$name"] ?? 0);
            if ($phase != activity::SETUP && $time) {
                $dates[] = ['dataid' => "time$name", 'label' => get_string("date:$name", 'mod_teamready'), 'timestamp' => $time];
            }
        }
        return $dates;
    }
}
