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

// Behat loads this file on its own, so there is no MOODLE_INTERNAL check.

require_once(__DIR__ . '/../../../../lib/behat/behat_base.php');

/**
 * Names Behat can use for pages and parts of this activity.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_teamready extends behat_base {
    /**
     * Pages reached with 'I am on the "NAME" "mod_teamready > TYPE" page'.
     *
     * @param string $type Results, Appeals, Teams or Questions.
     * @param string $identifier Name of the activity.
     * @return moodle_url
     */
    protected function resolve_page_instance_url(string $type, string $identifier): moodle_url {
        global $DB;
        $type = strtolower($type);
        if (!in_array($type, ['results', 'appeals', 'teams', 'questions'])) {
            throw new Exception("Unrecognised page type '$type'.");
        }
        $cm = $DB->get_record_sql(
            "SELECT cm.id FROM {course_modules} cm
               JOIN {modules} m ON m.id = cm.module AND m.name = 'teamready'
               JOIN {teamready} t ON t.id = cm.instance
              WHERE t.name = ?",
            [$identifier],
            MUST_EXIST
        );
        return new moodle_url("/mod/teamready/$type.php", ['id' => $cm->id]);
    }

    /**
     * The box of one question on a card.
     *
     * @return behat_component_named_selector[]
     */
    public static function get_partial_named_selectors(): array {
        return [
            new behat_component_named_selector('Question', [
                "//section[contains(@class, 'mod-teamready-question')][.//h4[normalize-space(.) = %locator%]]",
            ]),
        ];
    }
}
