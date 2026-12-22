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

namespace mod_teamready\event;

/**
 * An individual test was handed in.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class individual_submitted extends \core\event\base {
    /**
     * Fixed data of the event.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'teamready_attempts';
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event:individual_submitted', 'mod_teamready');
    }

    /**
     * What happened, for the log.
     *
     * @return string
     */
    public function get_description() {
        return "The individual test of the user with id '$this->relateduserid' was handed in"
            . ($this->other['auto'] ? ' because the team test opened.' : '.');
    }

    /**
     * Where it happened.
     *
     * @return \moodle_url
     */
    public function get_url() {
        return new \moodle_url('/mod/teamready/view.php', ['id' => $this->contextinstanceid]);
    }

    /**
     * Table and mapping used on restore.
     *
     * @return array
     */
    public static function get_objectid_mapping() {
        return ['db' => 'teamready_attempts', 'restore' => 'teamready_attempt'];
    }

    /**
     * Nothing in other is an id.
     *
     * @return array|false
     */
    public static function get_other_mapping() {
        return false;
    }
}
