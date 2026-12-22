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
use qtype_multichoice_single_question;
use question_bank;
use question_engine;
use question_usage_by_activity;
use stdClass;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->libdir . '/questionlib.php');
require_once($CFG->dirroot . '/question/engine/lib.php');

/**
 * The questions of an activity: picking them from the bank, and reading them while the test runs.
 *
 * @package    mod_teamready
 * @copyright  2026 DevLMS <contact@devlms.com>
 * @license    https://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
final class questions {
    /**
     * Number of questions.
     *
     * @param activity $activity
     * @return int
     */
    public static function count(activity $activity): int {
        global $DB;
        return $DB->count_records('teamready_slots', ['teamreadyid' => $activity->record->id]);
    }

    /**
     * The picked questions in order, before or during the test.
     *
     * @param activity $activity
     * @return stdClass[] Slot records with questionid, name, questiontext, questiontextformat, version and entryid.
     */
    public static function picked(activity $activity): array {
        global $DB;
        return $DB->get_records_sql(
            "SELECT s.id, s.slot, q.id AS questionid, q.name, q.questiontext, q.questiontextformat,
                    qv.version, qr.questionbankentryid AS entryid,
                    (SELECT MAX(l.version) FROM {question_versions} l
                      WHERE l.questionbankentryid = qr.questionbankentryid AND l.status = :ready) AS latest
               FROM {teamready_slots} s
               JOIN {question_references} qr ON qr.itemid = s.id AND qr.component = :component
                    AND qr.questionarea = :area AND qr.usingcontextid = :contextid
               JOIN {question_versions} qv ON qv.questionbankentryid = qr.questionbankentryid AND qv.version = qr.version
               JOIN {question} q ON q.id = qv.questionid
              WHERE s.teamreadyid = :id
           ORDER BY s.slot",
            [
                'ready' => 'ready', 'component' => 'mod_teamready', 'area' => 'slot',
                'contextid' => $activity->context->id, 'id' => $activity->record->id,
            ]
        );
    }

    /**
     * Contexts whose questions the current user may pick from.
     *
     * @param activity $activity
     * @return int[]
     */
    public static function bank_contexts(activity $activity): array {
        $caps = ['moodle/question:useall', 'moodle/question:usemine'];
        $contexts = [];
        if (class_exists(\core_question\local\bank\question_bank_helper::class)) {
            // Moodle 5.0 and later: this activity's own questions, and the question banks of the course.
            if (has_any_capability($caps, $activity->context)) {
                $contexts[] = $activity->context->id;
            }
            $banks = \core_question\local\bank\question_bank_helper::get_activity_instances_with_shareable_questions(
                incourseids: [$activity->course->id],
                havingcap: $caps
            );
            foreach ($banks as $bank) {
                $contexts[] = (int) $bank->contextid;
            }
        } else {
            // Moodle 4.5: this activity and every context above it.
            $above = new \core_question\local\bank\question_edit_contexts($activity->context);
            foreach ($above->having_one_cap($caps) as $context) {
                $contexts[] = $context->id;
            }
        }
        return array_values(array_unique($contexts));
    }

    /**
     * Questions of the bank a teacher can still add: newest ready version, one right answer, not picked yet.
     *
     * @param activity $activity
     * @return stdClass[] Keyed by question id, with name, questiontext, categoryid, categoryname and contextid.
     */
    public static function available(activity $activity): array {
        global $DB;
        $contexts = self::bank_contexts($activity);
        if (!$contexts) {
            return [];
        }
        [$in, $params] = $DB->get_in_or_equal($contexts, SQL_PARAMS_NAMED);
        $rows = $DB->get_records_sql(
            "SELECT q.id, q.name, q.questiontext, q.questiontextformat, q.createdby, qc.id AS categoryid,
                    qc.name AS categoryname, qc.contextid, qbe.id AS entryid
               FROM {question} q
               JOIN {question_versions} qv ON qv.questionid = q.id
               JOIN {question_bank_entries} qbe ON qbe.id = qv.questionbankentryid
               JOIN {question_categories} qc ON qc.id = qbe.questioncategoryid
               JOIN {qtype_multichoice_options} o ON o.questionid = q.id AND o.single = 1
              WHERE qc.contextid $in AND q.qtype = 'multichoice' AND q.parent = 0 AND qv.status = 'ready'
                    AND qv.version = (SELECT MAX(l.version) FROM {question_versions} l
                                       WHERE l.questionbankentryid = qbe.id AND l.status = 'ready')
                    AND (SELECT COUNT(1) FROM {question_answers} a
                          WHERE a.question = q.id AND a.fraction > 0.999999) = 1
                    AND NOT EXISTS (SELECT 1 FROM {question_references} r
                                      JOIN {teamready_slots} s ON s.id = r.itemid AND s.teamreadyid = :id
                                     WHERE r.questionbankentryid = qbe.id AND r.component = 'mod_teamready'
                                           AND r.questionarea = 'slot' AND r.usingcontextid = :using)
           ORDER BY qc.name, qc.id, q.name, q.id",
            $params + ['id' => $activity->record->id, 'using' => $activity->context->id]
        );
        return array_filter($rows, fn($row) => question_has_capability_on($row, 'use'));
    }

    /**
     * Adds questions at the end.
     *
     * @param activity $activity
     * @param int[] $questionids Anything that is not available is left out.
     * @return int How many were added.
     */
    public static function add(activity $activity, array $questionids): int {
        global $DB;
        self::require_editable($activity);
        $available = self::available($activity);
        $slot = self::count($activity);
        $added = 0;
        foreach (array_unique($questionids) as $questionid) {
            if (!isset($available[$questionid])) {
                continue;
            }
            $slotid = $DB->insert_record('teamready_slots', ['teamreadyid' => $activity->record->id, 'slot' => ++$slot]);
            $DB->insert_record('question_references', [
                'usingcontextid' => $activity->context->id,
                'component' => 'mod_teamready',
                'questionarea' => 'slot',
                'itemid' => $slotid,
                'questionbankentryid' => $available[$questionid]->entryid,
                'version' => $DB->get_field('question_versions', 'version', ['questionid' => $questionid], MUST_EXIST),
            ]);
            $added++;
        }
        return $added;
    }

    /**
     * Takes one question out and closes the gap.
     *
     * @param activity $activity
     * @param int $slot
     */
    public static function remove(activity $activity, int $slot): void {
        global $DB;
        self::require_editable($activity);
        $record = $DB->get_record(
            'teamready_slots',
            ['teamreadyid' => $activity->record->id, 'slot' => $slot],
            '*',
            MUST_EXIST
        );
        $DB->delete_records('question_references', [
            'usingcontextid' => $activity->context->id, 'component' => 'mod_teamready',
            'questionarea' => 'slot', 'itemid' => $record->id,
        ]);
        $DB->delete_records('teamready_slots', ['id' => $record->id]);
        $DB->execute(
            'UPDATE {teamready_slots} SET slot = slot - 1 WHERE teamreadyid = ? AND slot > ?',
            [$activity->record->id, $slot]
        );
    }

    /**
     * Moves a question one place.
     *
     * @param activity $activity
     * @param int $slot
     * @param int $by -1 is up, 1 is down.
     */
    public static function shift(activity $activity, int $slot, int $by): void {
        global $DB;
        self::require_editable($activity);
        $rows = $DB->get_records('teamready_slots', ['teamreadyid' => $activity->record->id], 'slot', 'slot, id');
        $other = $slot + ($by < 0 ? -1 : 1);
        if (isset($rows[$slot], $rows[$other])) {
            $DB->set_field('teamready_slots', 'slot', $other, ['id' => $rows[$slot]->id]);
            $DB->set_field('teamready_slots', 'slot', $slot, ['id' => $rows[$other]->id]);
        }
    }

    /**
     * Uses the newest version of a question that was edited in the bank after it was picked.
     *
     * @param activity $activity
     * @param int $slot
     */
    public static function use_latest(activity $activity, int $slot): void {
        global $DB;
        self::require_editable($activity);
        foreach (self::picked($activity) as $row) {
            if ($row->slot != $slot || $row->latest <= $row->version) {
                continue;
            }
            $questionid = $DB->get_field(
                'question_versions',
                'questionid',
                ['questionbankentryid' => $row->entryid, 'version' => $row->latest],
                MUST_EXIST
            );
            if (!self::usable(question_bank::load_question($questionid))) {
                throw new moodle_exception('error:notusable', 'mod_teamready');
            }
            $DB->set_field('question_references', 'version', $row->latest, [
                'usingcontextid' => $activity->context->id, 'component' => 'mod_teamready',
                'questionarea' => 'slot', 'itemid' => $row->id,
            ]);
        }
    }

    /**
     * Whether a question works on a scratch card.
     *
     * @param \question_definition $question
     * @return bool
     */
    private static function usable(\question_definition $question): bool {
        if (!$question instanceof qtype_multichoice_single_question) {
            return false;
        }
        return count(array_filter($question->answers, fn($answer) => $answer->fraction > 0.999999)) == 1;
    }

    /**
     * Questions can change only before the test has started.
     *
     * @param activity $activity
     */
    private static function require_editable(activity $activity): void {
        if ($activity->phase() != activity::SETUP) {
            throw new moodle_exception('error:started', 'mod_teamready');
        }
    }

    /**
     * Starts the one question usage that everybody answers from, so the options have the same letters for the whole class.
     *
     * @param activity $activity
     * @return int The usage id.
     */
    public static function start_usage(activity $activity): int {
        $usage = question_engine::make_questions_usage_by_activity('mod_teamready', $activity->context);
        $usage->set_preferred_behaviour('deferredfeedback');
        foreach (self::picked($activity) as $row) {
            $usage->add_question(question_bank::load_question($row->questionid), 1);
        }
        $usage->start_all_questions();
        question_engine::save_questions_usage_by_activity($usage);
        return $usage->get_id();
    }

    /**
     * Removes the usage when the activity goes back to the start.
     *
     * @param activity $activity
     */
    public static function drop_usage(activity $activity): void {
        question_engine::delete_questions_usage_by_activity($activity->record->qubaid);
        $activity->usage = null;
    }

    /**
     * The usage everybody answers from.
     *
     * @param activity $activity
     * @return question_usage_by_activity
     */
    private static function usage(activity $activity): question_usage_by_activity {
        if (!$activity->usage || $activity->usage->get_id() != $activity->record->qubaid) {
            $activity->usage = question_engine::load_questions_usage_by_activity($activity->record->qubaid);
        }
        return $activity->usage;
    }

    /**
     * Question texts and options, ready to show. Nothing here says which option is right.
     *
     * @param activity $activity
     * @return array[] Slot number to ['slot', 'text', 'options' => [['choice', 'letter', 'text']]].
     */
    public static function display(activity $activity): array {
        $usage = self::usage($activity);
        $out = [];
        foreach ($usage->get_slots() as $slot) {
            $attempt = $usage->get_question_attempt($slot);
            /** @var qtype_multichoice_single_question $question */
            $question = $attempt->get_question();
            $options = [];
            foreach (array_values($question->get_order($attempt)) as $choice => $answerid) {
                $answer = $question->answers[$answerid];
                $options[] = [
                    'choice' => $choice,
                    'letter' => self::letter($choice),
                    'text' => $question->make_html_inline($question->format_text(
                        $answer->answer,
                        $answer->answerformat,
                        $attempt,
                        'question',
                        'answer',
                        $answerid
                    )),
                ];
            }
            $out[$slot] = ['slot' => $slot, 'text' => $question->format_questiontext($attempt), 'options' => $options];
        }
        return $out;
    }

    /**
     * Short plain text of each question, for tables.
     *
     * @param activity $activity
     * @return string[] Slot number to text.
     */
    public static function titles(activity $activity): array {
        $titles = [];
        foreach (self::picked($activity) as $row) {
            $titles[$row->slot] = self::plain($row->questiontext, $row->questiontextformat);
        }
        return $titles;
    }

    /**
     * Question text as one short plain line.
     *
     * @param string $text
     * @param int $format
     * @return string
     */
    public static function plain(string $text, int $format): string {
        $text = format_text($text, $format, ['noclean' => false, 'para' => false]);
        return shorten_text(trim(preg_replace('/\s+/u', ' ', html_to_text($text, 0, false))), 110);
    }

    /**
     * Letter of an option.
     *
     * @param int $choice
     * @return string
     */
    public static function letter(int $choice): string {
        return $choice < 26 ? chr(65 + $choice) : (string) ($choice + 1);
    }

    /**
     * Checks one option on the server.
     *
     * @param activity $activity
     * @param int $slot
     * @param int $choice
     * @return bool Whether it is the right one.
     */
    public static function is_right(activity $activity, int $slot, int $choice): bool {
        $usage = self::usage($activity);
        if (!in_array($slot, $usage->get_slots())) {
            throw new moodle_exception('error:question', 'mod_teamready');
        }
        $attempt = $usage->get_question_attempt($slot);
        $question = $attempt->get_question();
        if ($choice < 0 || $choice >= count($question->get_order($attempt))) {
            throw new moodle_exception('error:question', 'mod_teamready');
        }
        return $question->grade_response(['answer' => $choice])[0] > 0.999999;
    }

    /**
     * The right option. Call this only when the team test is over.
     *
     * @param activity $activity
     * @param int $slot
     * @return int
     */
    public static function right_choice(activity $activity, int $slot): int {
        $usage = self::usage($activity);
        $count = count($usage->get_question($slot)->get_order($usage->get_question_attempt($slot)));
        for ($choice = 0; $choice < $count; $choice++) {
            if (self::is_right($activity, $slot, $choice)) {
                return $choice;
            }
        }
        return -1;
    }
}
