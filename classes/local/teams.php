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

namespace mod_teamready\local;

use moodle_exception;
use stdClass;

/**
 * Teams. They come from Moodle groups and are fixed when the team test opens.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class teams {
    /** @var string The student is in no group. */
    public const NONE = 'none';
    /** @var string The student is in two groups or more. */
    public const SEVERAL = 'several';

    /**
     * Students who can take part.
     *
     * @param activity $activity
     * @return stdClass[] Users by id.
     */
    public static function students(activity $activity): array {
        $fields = \core_user\fields::for_userpic()->get_sql('u', false, '', '', false)->selects;
        return get_enrolled_users($activity->context, 'mod/teamready:attempt', 0, $fields, 'u.lastname, u.firstname', 0, 0, true);
    }

    /**
     * Groups that count as teams.
     *
     * @param activity $activity
     * @return stdClass[] Groups by id, in name order.
     */
    public static function groups(activity $activity): array {
        $groups = groups_get_all_groups($activity->course->id, 0, $activity->record->groupingid);
        \core_collator::asort_objects_by_property($groups, 'name', \core_collator::SORT_NATURAL);
        return $groups;
    }

    /**
     * In which of these groups each person is, as Moodle has it now.
     *
     * @param activity $activity
     * @return array[] User id to a list of group ids.
     */
    public static function live(activity $activity): array {
        global $DB;
        $groups = array_keys(self::groups($activity));
        if (!$groups) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($groups);
        $live = [];
        $rows = $DB->get_recordset_select('groups_members', "groupid $in", $params, 'groupid', 'userid, groupid');
        foreach ($rows as $row) {
            $live[$row->userid][] = (int) $row->groupid;
        }
        $rows->close();
        return $live;
    }

    /**
     * Fixes the teams. Students in no group or in several are left out and shown to the teacher.
     * The team test is open already, so a quick student may have a team and scratches: those stay as they are.
     *
     * @param activity $activity
     */
    public static function form(activity $activity): void {
        global $DB;
        $lock = activity::lock('teams_' . $activity->record->id);
        try {
            $placed = $DB->get_records_menu(
                'teamready_members',
                ['teamreadyid' => $activity->record->id],
                '',
                'userid, teamid'
            );
            $live = self::live($activity);
            foreach (self::students($activity) as $student) {
                if (!isset($placed[$student->id]) && count($live[$student->id] ?? []) == 1) {
                    self::put($activity, $student->id, $live[$student->id][0]);
                }
            }
        } finally {
            $lock->release();
        }
    }

    /**
     * Removes the fixed teams. Only while no team has scratched.
     *
     * @param activity $activity
     */
    public static function dissolve(activity $activity): void {
        global $DB;
        $DB->delete_records('teamready_members', ['teamreadyid' => $activity->record->id]);
        $DB->delete_records('teamready_teams', ['teamreadyid' => $activity->record->id]);
    }

    /**
     * Puts a student in the team of a group, and makes the team when it is new.
     *
     * @param activity $activity
     * @param int $userid
     * @param int $groupid
     */
    private static function put(activity $activity, int $userid, int $groupid): void {
        global $DB;
        $key = ['teamreadyid' => $activity->record->id];
        $teamid = $DB->get_field('teamready_teams', 'id', $key + ['groupid' => $groupid]);
        if (!$teamid) {
            $teamid = $DB->insert_record('teamready_teams', $key + [
                'groupid' => $groupid, 'name' => groups_get_group_name($groupid),
            ]);
        }
        $member = $DB->get_field('teamready_members', 'id', $key + ['userid' => $userid]);
        if ($member) {
            $DB->set_field('teamready_members', 'teamid', $teamid, ['id' => $member]);
        } else {
            $DB->insert_record('teamready_members', $key + ['teamid' => $teamid, 'userid' => $userid]);
        }
    }

    /**
     * The team of a student once teams are fixed. Someone who joined a group later enters its team while the team test runs.
     *
     * @param activity $activity
     * @param int $userid
     * @return stdClass|string The team, or NONE or SEVERAL.
     */
    public static function own(activity $activity, int $userid): stdClass|string {
        global $DB;
        $key = ['teamreadyid' => $activity->record->id, 'userid' => $userid];
        if (!$DB->record_exists('teamready_members', $key)) {
            $live = self::live($activity)[$userid] ?? [];
            if (count($live) != 1) {
                return $live ? self::SEVERAL : self::NONE;
            }
            if ($activity->phase() != activity::TEAM) {
                return self::NONE;
            }
            $lock = activity::lock('teams_' . $activity->record->id);
            try {
                if (!$DB->record_exists('teamready_members', $key)) {
                    self::put($activity, $userid, $live[0]);
                }
            } finally {
                $lock->release();
            }
        }
        return self::get($DB->get_field('teamready_members', 'teamid', $key, MUST_EXIST));
    }

    /**
     * One team with the current name of its group.
     *
     * @param int $teamid
     * @return stdClass
     */
    public static function get(int $teamid): stdClass {
        global $DB;
        return $DB->get_record_sql(
            'SELECT t.id, t.teamreadyid, t.groupid, COALESCE(g.name, t.name) AS name
               FROM {teamready_teams} t LEFT JOIN {groups} g ON g.id = t.groupid
              WHERE t.id = ?',
            [$teamid],
            MUST_EXIST
        );
    }

    /**
     * The team or an error the student understands.
     *
     * @param activity $activity
     * @param int $userid
     * @return stdClass
     */
    public static function require_own(activity $activity, int $userid): stdClass {
        $team = self::own($activity, $userid);
        if (is_string($team)) {
            throw new moodle_exception("team:$team", 'mod_teamready');
        }
        return $team;
    }

    /**
     * The fixed teams.
     *
     * @param activity $activity
     * @param int[]|null $groups Only teams of these groups; null is every team.
     * @return stdClass[] By team id, in name order, each with members (user ids).
     */
    public static function all(activity $activity, ?array $groups = null): array {
        global $DB;
        $teams = $DB->get_records_sql(
            'SELECT t.id, t.groupid, COALESCE(g.name, t.name) AS name
               FROM {teamready_teams} t LEFT JOIN {groups} g ON g.id = t.groupid
              WHERE t.teamreadyid = ?',
            [$activity->record->id]
        );
        if ($groups !== null) {
            $teams = array_filter($teams, fn($team) => in_array($team->groupid, $groups));
        }
        foreach ($teams as $team) {
            $team->members = [];
        }
        foreach ($DB->get_records('teamready_members', ['teamreadyid' => $activity->record->id], 'id') as $member) {
            if (isset($teams[$member->teamid])) {
                $teams[$member->teamid]->members[] = (int) $member->userid;
            }
        }
        \core_collator::asort_objects_by_property($teams, 'name', \core_collator::SORT_NATURAL);
        return $teams;
    }

    /**
     * Follows the groups as they are now: moves students who changed group and adds those who joined one.
     * A student who is now in no group or in several stays where they are.
     *
     * @param activity $activity
     * @return int How many students moved or were added.
     */
    public static function follow_groups(activity $activity): int {
        $lock = activity::lock('teams_' . $activity->record->id);
        try {
            $moves = self::moves($activity);
            foreach ($moves as $userid => $groupid) {
                self::put($activity, $userid, $groupid);
            }
        } finally {
            $lock->release();
        }
        if ($moves && $activity->record->timegraded) {
            results::push($activity, array_keys($moves));
        }
        return count($moves);
    }

    /**
     * Students whose group is no longer the group of their team.
     *
     * @param activity $activity
     * @return int[] User id to the group they are in now.
     */
    public static function moves(activity $activity): array {
        $current = [];
        foreach (self::all($activity) as $team) {
            $current += array_fill_keys($team->members, (int) $team->groupid);
        }
        $moves = [];
        $students = self::students($activity);
        foreach (self::live($activity) as $userid => $groups) {
            if (isset($students[$userid]) && count($groups) == 1 && ($current[$userid] ?? 0) != $groups[0]) {
                $moves[$userid] = $groups[0];
            }
        }
        return $moves;
    }

    /**
     * Students a teacher has to look at.
     *
     * @param activity $activity
     * @return array[] NONE and SEVERAL to a list of users.
     */
    public static function problems(activity $activity): array {
        $live = self::live($activity);
        $problems = [self::NONE => [], self::SEVERAL => []];
        foreach (self::students($activity) as $id => $student) {
            $count = count($live[$id] ?? []);
            if ($count != 1) {
                $problems[$count ? self::SEVERAL : self::NONE][$id] = $student;
            }
        }
        return $problems;
    }

    /**
     * Spreads the students without a team at random over new groups of nearly the same size.
     *
     * @param activity $activity
     * @param int $number How many new teams.
     * @return int How many teams were made.
     */
    public static function spread(activity $activity, int $number): int {
        global $CFG, $DB;
        require_once($CFG->dirroot . '/group/lib.php');
        $lock = activity::lock('teams_' . $activity->record->id);
        try {
            $students = array_keys(self::problems($activity)[self::NONE]);
            if (!$students) {
                throw new moodle_exception('error:everyoneplaced', 'mod_teamready');
            }
            if ($number < 1 || $number > count($students)) {
                throw new moodle_exception('error:teamcount', 'mod_teamready', '', count($students));
            }
            $grouping = $activity->record->groupingid;
            if (!$grouping && !self::groups($activity)) {
                // A grouping of its own keeps these teams apart from groups other activities make later.
                $grouping = groups_create_grouping((object) [
                    'courseid' => $activity->course->id,
                    'name' => self::free_name(
                        'groupings',
                        $activity,
                        get_string('groupingname', 'mod_teamready', $activity->record->name)
                    ),
                ]);
                $DB->set_field('teamready', 'groupingid', $grouping, ['id' => $activity->record->id]);
                $activity->reload();
            }
            shuffle($students);
            $groups = [];
            $next = 1;
            for ($i = 0; $i < $number; $i++) {
                do {
                    $name = get_string('teamname', 'mod_teamready', $next++);
                } while ($DB->record_exists('groups', ['courseid' => $activity->course->id, 'name' => $name]));
                $groups[$i] = groups_create_group((object) ['courseid' => $activity->course->id, 'name' => $name]);
                if ($grouping) {
                    groups_assign_grouping($grouping, $groups[$i]);
                }
            }
            foreach ($students as $i => $userid) {
                groups_add_member($groups[$i % $number], $userid);
            }
        } finally {
            $lock->release();
        }
        if ($activity->phase() == activity::TEAM) {
            self::follow_groups($activity);
        }
        return $number;
    }

    /**
     * A name nobody in the course uses yet.
     *
     * @param string $table
     * @param activity $activity
     * @param string $name
     * @return string
     */
    private static function free_name(string $table, activity $activity, string $name): string {
        global $DB;
        $name = \core_text::substr($name, 0, 240);
        for ($free = $name, $i = 2; $DB->record_exists($table, ['courseid' => $activity->course->id, 'name' => $free]); $i++) {
            $free = "$name ($i)";
        }
        return $free;
    }
}
