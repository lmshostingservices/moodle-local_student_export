<?php
// This file is part of Moodle - http://moodle.org/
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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

// This file is part of Moodle - http://moodle.org/.

namespace local_student_export\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Get completed activities for a selected user, course, and evidence category.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_completed_activities extends external_api {
    /**
     * Execute parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
            'courseid' => new external_value(PARAM_INT, 'Course ID'),
            'category' => new external_value(PARAM_ALPHA, 'Evidence category: quiz, assign, or knowledgecheck'),
        ]);
    }

    /**
     * Execute.
     *
     * @param int $userid
     * @param int $courseid
     * @param string $category
     * @return array
     */
    public static function execute(int $userid, int $courseid, string $category): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'userid' => $userid,
            'courseid' => $courseid,
            'category' => $category,
        ]);

        $userid = (int)$params['userid'];
        $courseid = (int)$params['courseid'];
        $category = $params['category'];

        $systemcontext = context_system::instance();
        self::validate_context($systemcontext);
        require_capability('local/student_export:view', $systemcontext);

        if (!$DB->record_exists('user', ['id' => $userid, 'deleted' => 0])) {
            throw new \moodle_exception('errorinvaliduser', 'local_student_export');
        }

        if (!$DB->record_exists('course', ['id' => $courseid])) {
            throw new \moodle_exception('errorinvalidcourse', 'local_student_export');
        }

        switch ($category) {
            case 'quiz':
                return self::get_completed_quizzes($userid, $courseid);

            case 'assign':
                return self::get_completed_assignments($userid, $courseid);

            case 'knowledgecheck':
                return self::get_completed_knowledge_checks($userid, $courseid);

            default:
                throw new \moodle_exception('invalidparameter', 'debug', '', 'category');
        }
    }

    /**
     * Get completed quiz attempts.
     *
     * @param int $userid
     * @param int $courseid
     * @return array
     */
    private static function get_completed_quizzes(int $userid, int $courseid): array {
        global $DB;

        $sql = "SELECT cm.id AS cmid,
                       q.id AS instanceid,
                       q.name,
                       MAX(qa.timefinish) AS completedtime,
                       MAX(qa.sumgrades) AS rawgrade,
                       q.grade AS maxgrade,
                       COUNT(qa.id) AS attemptcount
                  FROM {quiz} q
                  JOIN {course_modules} cm
                    ON cm.instance = q.id
                  JOIN {modules} m
                    ON m.id = cm.module
                   AND m.name = :modname
                  JOIN {quiz_attempts} qa
                    ON qa.quiz = q.id
                   AND qa.userid = :userid
                   AND qa.state = :statefinished
                 WHERE q.course = :courseid
                   AND cm.course = q.course
                   AND cm.visible = 1
              GROUP BY cm.id, q.id, q.name, q.grade
              ORDER BY q.name ASC";

        $records = $DB->get_records_sql($sql, [
            'modname' => 'quiz',
            'userid' => $userid,
            'statefinished' => 'finished',
            'courseid' => $courseid,
        ]);

        $activities = [];

        foreach ($records as $record) {
            $grade = null;

            if ($record->rawgrade !== null && (float)$record->maxgrade > 0) {
                $grade = round((float)$record->rawgrade, 2) . ' / ' . round((float)$record->maxgrade, 2);
            }

            $activities[] = [
                'cmid' => (int)$record->cmid,
                'instanceid' => (int)$record->instanceid,
                'name' => $record->name,
                'type' => 'quiz',
                'completedtime' => (int)$record->completedtime,
                'completedtimestr' => userdate((int)$record->completedtime),
                'status' => 'Completed',
                'grade' => $grade ?? '',
                'attemptcount' => (int)$record->attemptcount,
            ];
        }

        return $activities;
    }

    /**
     * Get submitted assignments.
     *
     * @param int $userid
     * @param int $courseid
     * @return array
     */
    private static function get_completed_assignments(int $userid, int $courseid): array {
        global $DB;

        $sql = "SELECT cm.id AS cmid,
                       a.id AS instanceid,
                       a.name,
                       s.timemodified AS completedtime,
                       s.status,
                       g.grade
                  FROM {assign} a
                  JOIN {course_modules} cm
                    ON cm.instance = a.id
                  JOIN {modules} m
                    ON m.id = cm.module
                   AND m.name = :modname
                  JOIN {assign_submission} s
                    ON s.assignment = a.id
                   AND s.userid = :userid
                   AND s.latest = 1
                   AND s.status = :submitted
             LEFT JOIN {assign_grades} g
                    ON g.assignment = a.id
                   AND g.userid = s.userid
                   AND g.attemptnumber = s.attemptnumber
                 WHERE a.course = :courseid
                   AND cm.course = a.course
                   AND cm.visible = 1
              ORDER BY a.name ASC";

        $records = $DB->get_records_sql($sql, [
            'modname' => 'assign',
            'userid' => $userid,
            'submitted' => 'submitted',
            'courseid' => $courseid,
        ]);

        $activities = [];

        foreach ($records as $record) {
            $grade = '';

            if ($record->grade !== null && (float)$record->grade >= 0) {
                $grade = round((float)$record->grade, 2);
            }

            $activities[] = [
                'cmid' => (int)$record->cmid,
                'instanceid' => (int)$record->instanceid,
                'name' => $record->name,
                'type' => 'assign',
                'completedtime' => (int)$record->completedtime,
                'completedtimestr' => userdate((int)$record->completedtime),
                'status' => ucfirst($record->status),
                'grade' => $grade,
                'attemptcount' => 1,
            ];
        }

        return $activities;
    }

    /**
     * Get completed custom knowledge check activities.
     *
     * Only show knowledge checks when the student has both:
     * 1. A completed attempt (status = 1), and
     * 2. Moodle completion marked done.
     *
     * @param int $userid
     * @param int $courseid
     * @return array
     */
    private static function get_completed_knowledge_checks(int $userid, int $courseid): array {
        global $DB;

        if (!$DB->record_exists('modules', ['name' => 'knowledgecheck'])) {
            return [];
        }

        if (!$DB->get_manager()->table_exists('knowledgecheck_attempts')) {
            return [];
        }

        if (!$DB->get_manager()->table_exists('course_modules_completion')) {
            return [];
        }

        $sql = "SELECT cm.id AS cmid,
                   kc.id AS instanceid,
                   kc.name,
                   MAX(kca.timeended) AS completedtime,
                   COUNT(DISTINCT kca.id) AS attemptcount
              FROM {knowledgecheck} kc
              JOIN {course_modules} cm
                ON cm.instance = kc.id
              JOIN {modules} m
                ON m.id = cm.module
               AND m.name = :modname
              JOIN {knowledgecheck_attempts} kca
                ON kca.knowledgecheckid = kc.id
               AND kca.userid = :userid
               AND kca.status = :completedstatus
              JOIN {course_modules_completion} cmc
                ON cmc.coursemoduleid = cm.id
               AND cmc.userid = :cmcuserid
               AND cmc.completionstate > 0
             WHERE kc.course = :courseid
               AND cm.course = kc.course
               AND cm.visible = 1
          GROUP BY cm.id, kc.id, kc.name
          ORDER BY kc.name ASC";

        $records = $DB->get_records_sql($sql, [
        'modname' => 'knowledgecheck',
        'userid' => $userid,
        'completedstatus' => 1,
        'cmcuserid' => $userid,
        'courseid' => $courseid,
        ]);

        $activities = [];

        foreach ($records as $record) {
            $activities[] = [
            'cmid' => (int)$record->cmid,
            'instanceid' => (int)$record->instanceid,
            'name' => $record->name,
            'type' => 'knowledgecheck',
            'completedtime' => (int)$record->completedtime,
            'completedtimestr' => userdate((int)$record->completedtime),
            'status' => 'Completed',
            'grade' => '',
            'attemptcount' => (int)$record->attemptcount,
            ];
        }

        return $activities;
    }

    /**
     * Execute returns.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(
            new external_single_structure([
                'cmid' => new external_value(PARAM_INT, 'Course module ID'),
                'instanceid' => new external_value(PARAM_INT, 'Activity instance ID'),
                'name' => new external_value(PARAM_TEXT, 'Activity name'),
                'type' => new external_value(PARAM_ALPHA, 'Activity type'),
                'completedtime' => new external_value(PARAM_INT, 'Completion timestamp'),
                'completedtimestr' => new external_value(PARAM_TEXT, 'Formatted completion time'),
                'status' => new external_value(PARAM_TEXT, 'Completion status'),
                'grade' => new external_value(PARAM_TEXT, 'Grade', VALUE_OPTIONAL),
                'attemptcount' => new external_value(PARAM_INT, 'Attempt count'),
            ])
        );
    }
}
