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

/**
 * Behat data steps.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class behat_mod_teamready_generator extends behat_generator_base {
    /**
     * Things that can be made with "the following ... exist".
     *
     * @return array
     */
    protected function get_creatable_entities(): array {
        return [
            'question sets' => [
                'singular' => 'question set',
                'datagenerator' => 'question_set',
                'required' => ['teamready', 'number'],
                'switchids' => ['teamready' => 'teamreadyid'],
            ],
            'phases' => [
                'singular' => 'phase',
                'datagenerator' => 'phase',
                'required' => ['teamready', 'phase'],
                'switchids' => ['teamready' => 'teamreadyid'],
            ],
            'scratches' => [
                'singular' => 'scratch',
                'datagenerator' => 'scratch',
                'required' => ['teamready', 'user', 'question', 'option'],
                'switchids' => ['teamready' => 'teamreadyid', 'user' => 'userid'],
            ],
        ];
    }

    /**
     * Instance id from the name of the activity.
     *
     * @param string $name
     * @return int
     */
    protected function get_teamready_id(string $name): int {
        global $DB;
        return $DB->get_field('teamready', 'id', ['name' => $name], MUST_EXIST);
    }
}
