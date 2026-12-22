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
 * An appeal was accepted or refused.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class appeal_decided extends \core\event\base {
    /**
     * Fixed data of the event.
     */
    protected function init() {
        $this->data['crud'] = 'u';
        $this->data['edulevel'] = self::LEVEL_TEACHING;
        $this->data['objecttable'] = 'teamready_appeals';
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event:appeal_decided', 'mod_teamready');
    }

    /**
     * What happened, for the log.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' " . ($this->other['accepted'] ? 'accepted' : 'refused')
            . " the appeal of the team with id '{$this->other['teamid']}' for question {$this->other['slot']}.";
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
        return ['db' => 'teamready_appeals', 'restore' => 'teamready_appeal'];
    }

    /**
     * The team id changes on restore.
     *
     * @return array|false
     */
    public static function get_other_mapping() {
        return ['teamid' => ['db' => 'teamready_teams', 'restore' => 'teamready_team']];
    }
}
