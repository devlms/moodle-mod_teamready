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

namespace mod_teamready\privacy;

use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\helper;
use core_privacy\local\request\transform;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;

/**
 * Personal data: individual tests, team membership, who scratched, and appeals.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\core_userlist_provider,
    \core_privacy\local\request\plugin\provider {
    /**
     * What is stored.
     *
     * @param collection $collection
     * @return collection
     */
    public static function get_metadata(collection $collection): collection {
        $tables = [
            'teamready_attempts' => ['userid', 'timestart', 'timefinish', 'autofinished', 'rightcount'],
            'teamready_responses' => ['slot', 'choice', 'isright'],
            'teamready_members' => ['userid', 'teamid'],
            'teamready_scratches' => ['userid', 'slot', 'choice', 'isright', 'timecreated'],
            'teamready_appeals' => ['userid', 'slot', 'reason', 'status', 'reply', 'decidedby', 'timecreated', 'timedecided'],
        ];
        foreach ($tables as $table => $fields) {
            $names = [];
            foreach ($fields as $field) {
                $names[$field] = "privacy:metadata:$field";
            }
            $collection->add_database_table($table, $names, "privacy:metadata:$table");
        }
        return $collection;
    }

    /**
     * SQL for the activities a person has data in, or the people with data in an activity.
     *
     * @return string[] Queries with the columns instanceid and userid.
     */
    private static function sources(): array {
        return [
            'SELECT teamreadyid AS instanceid, userid FROM {teamready_attempts}',
            'SELECT teamreadyid AS instanceid, userid FROM {teamready_members}',
            'SELECT t.teamreadyid AS instanceid, s.userid FROM {teamready_scratches} s JOIN {teamready_teams} t ON t.id = s.teamid',
            'SELECT t.teamreadyid AS instanceid, a.userid FROM {teamready_appeals} a JOIN {teamready_teams} t ON t.id = a.teamid',
            'SELECT t.teamreadyid AS instanceid, a.decidedby AS userid FROM {teamready_appeals} a
               JOIN {teamready_teams} t ON t.id = a.teamid',
        ];
    }

    /**
     * Activities with data of a person.
     *
     * @param int $userid
     * @return contextlist
     */
    public static function get_contexts_for_userid(int $userid): contextlist {
        $list = new contextlist();
        foreach (self::sources() as $source) {
            $list->add_from_sql(
                "SELECT ctx.id FROM {context} ctx
                   JOIN {course_modules} cm ON cm.id = ctx.instanceid AND ctx.contextlevel = :level
                   JOIN {modules} m ON m.id = cm.module AND m.name = 'teamready'
                   JOIN ($source) d ON d.instanceid = cm.instance
                  WHERE d.userid = :userid",
                ['level' => CONTEXT_MODULE, 'userid' => $userid]
            );
        }
        return $list;
    }

    /**
     * People with data in an activity.
     *
     * @param userlist $userlist
     */
    public static function get_users_in_context(userlist $userlist) {
        $id = self::instance($userlist->get_context());
        if ($id) {
            foreach (self::sources() as $source) {
                $userlist->add_from_sql(
                    'userid',
                    "SELECT d.userid FROM ($source) d WHERE d.instanceid = :id AND d.userid > 0",
                    ['id' => $id]
                );
            }
        }
    }

    /**
     * Instance id behind a context.
     *
     * @param \context $context
     * @return int 0 when it is something else.
     */
    private static function instance(\context $context): int {
        if (!$context instanceof \context_module) {
            return 0;
        }
        $cm = get_coursemodule_from_id('teamready', $context->instanceid);
        return $cm ? (int) $cm->instance : 0;
    }

    /**
     * Writes the data of a person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function export_user_data(approved_contextlist $contextlist) {
        global $DB;
        $user = $contextlist->get_user();
        foreach ($contextlist->get_contexts() as $context) {
            if (!($id = self::instance($context))) {
                continue;
            }
            $data = helper::get_context_data($context, $user);
            $attempt = $DB->get_record('teamready_attempts', ['teamreadyid' => $id, 'userid' => $user->id]);
            if ($attempt) {
                $data->individual = [
                    'started' => transform::datetime($attempt->timestart),
                    'handedin' => $attempt->timefinish ? transform::datetime($attempt->timefinish) : null,
                    'right' => $attempt->rightcount,
                    'answers' => array_values(array_map(fn($row) => [
                        'question' => $row->slot,
                        'answer' => \mod_teamready\local\questions::letter($row->choice),
                        'right' => transform::yesno($row->isright),
                    ], $DB->get_records('teamready_responses', ['attemptid' => $attempt->id], 'slot'))),
                ];
            }
            $data->team = $DB->get_field_sql(
                'SELECT t.name FROM {teamready_teams} t JOIN {teamready_members} m ON m.teamid = t.id
                  WHERE m.teamreadyid = ? AND m.userid = ?',
                [$id, $user->id]
            ) ?: null;
            $data->scratches = array_values(array_map(fn($row) => [
                'question' => $row->slot,
                'answer' => \mod_teamready\local\questions::letter($row->choice),
                'right' => transform::yesno($row->isright),
                'time' => transform::datetime($row->timecreated),
            ], $DB->get_records_sql(
                'SELECT s.* FROM {teamready_scratches} s JOIN {teamready_teams} t ON t.id = s.teamid
                  WHERE t.teamreadyid = ? AND s.userid = ? ORDER BY s.id',
                [$id, $user->id]
            )));
            $data->appeals = array_values(array_map(fn($row) => [
                'question' => $row->slot,
                'reason' => $row->reason,
                'reply' => $row->reply,
                'accepted' => $row->status == \mod_teamready\local\appeals::WAITING ? null
                    : transform::yesno($row->status == \mod_teamready\local\appeals::ACCEPTED),
                'written_by_you' => transform::yesno($row->userid == $user->id),
                'decided_by_you' => transform::yesno($row->decidedby == $user->id),
                'time' => transform::datetime($row->timecreated),
            ], $DB->get_records_sql(
                'SELECT a.* FROM {teamready_appeals} a JOIN {teamready_teams} t ON t.id = a.teamid
                  WHERE t.teamreadyid = ? AND (a.userid = ? OR a.decidedby = ?) ORDER BY a.id',
                [$id, $user->id, $user->id]
            )));
            writer::with_context($context)->export_data([], $data);
            helper::export_context_files($context, $user);
        }
    }

    /**
     * Deletes all personal data of an activity.
     *
     * @param \context $context
     */
    public static function delete_data_for_all_users_in_context(\context $context) {
        global $CFG;
        if ($id = self::instance($context)) {
            require_once($CFG->dirroot . '/mod/teamready/lib.php');
            teamready_delete_userdata($id);
        }
    }

    /**
     * Deletes the data of one person.
     *
     * @param approved_contextlist $contextlist
     */
    public static function delete_data_for_user(approved_contextlist $contextlist) {
        foreach ($contextlist->get_contexts() as $context) {
            self::delete_users($context, [$contextlist->get_user()->id]);
        }
    }

    /**
     * Deletes the data of several people in one activity.
     *
     * @param approved_userlist $userlist
     */
    public static function delete_data_for_users(approved_userlist $userlist) {
        self::delete_users($userlist->get_context(), $userlist->get_userids());
    }

    /**
     * Deletes individual tests and membership. Scratches and appeals belong to the whole team: they stay, without the name.
     *
     * @param \context $context
     * @param int[] $userids
     */
    private static function delete_users(\context $context, array $userids): void {
        global $DB;
        $id = self::instance($context);
        if (!$id || !$userids) {
            return;
        }
        [$in, $params] = $DB->get_in_or_equal($userids, SQL_PARAMS_NAMED);
        $params['id'] = $id;
        $DB->delete_records_select(
            'teamready_responses',
            "attemptid IN (SELECT id FROM {teamready_attempts} WHERE teamreadyid = :id AND userid $in)",
            $params
        );
        $DB->delete_records_select('teamready_attempts', "teamreadyid = :id AND userid $in", $params);
        $DB->delete_records_select('teamready_members', "teamreadyid = :id AND userid $in", $params);
        $teams = 'teamid IN (SELECT id FROM {teamready_teams} WHERE teamreadyid = :id)';
        $DB->set_field_select('teamready_scratches', 'userid', 0, "$teams AND userid $in", $params);
        $DB->set_field_select('teamready_appeals', 'userid', 0, "$teams AND userid $in", $params);
        $DB->set_field_select('teamready_appeals', 'decidedby', 0, "$teams AND decidedby $in", $params);
    }
}
