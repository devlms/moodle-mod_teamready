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
 * A team scratched an option.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class option_scratched extends \core\event\base {
    /**
     * Fixed data of the event.
     */
    protected function init() {
        $this->data['crud'] = 'c';
        $this->data['edulevel'] = self::LEVEL_PARTICIPATING;
        $this->data['objecttable'] = 'teamready_scratches';
    }

    /**
     * Name of the event.
     *
     * @return string
     */
    public static function get_name() {
        return get_string('event:option_scratched', 'mod_teamready');
    }

    /**
     * What happened, for the log.
     *
     * @return string
     */
    public function get_description() {
        return "The user with id '$this->userid' scratched an option of question {$this->other['slot']} for the team with id"
            . " '{$this->other['teamid']}': " . ($this->other['right'] ? 'right' : 'wrong') . ", try {$this->other['try']}.";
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
        return ['db' => 'teamready_scratches', 'restore' => 'teamready_scratch'];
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
