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

use context_course;
use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Get courses for a selected user.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class get_user_courses extends external_api {
    /**
     * Execute parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'userid' => new external_value(PARAM_INT, 'User ID'),
        ]);
    }

    /**
     * Execute.
     *
     * @param int $userid
     * @return array
     */
    public static function execute(int $userid): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'userid' => $userid,
        ]);

        $userid = (int)$params['userid'];

        $systemcontext = context_system::instance();
        self::validate_context($systemcontext);
        require_capability('local/student_export:view', $systemcontext);

        if (
            !$DB->record_exists('user', [
            'id' => $userid,
            'deleted' => 0,
            ])
        ) {
            throw new \moodle_exception('errorinvaliduser', 'local_student_export');
        }

        // V0.2.0 FIX: Source courses from block_trainingplan_userseq, not user_enrolments.
        //
        // The previous query filtered on ue.status = 0 (ENROL_USER_ACTIVE). block_trainingplan
        // suspends cohort enrolments for non-IP units, so students who have finished all their
        // units (outcome = C/CT/RPL) have zero active enrolments and the export returned an
        // empty list — "No enrolled courses found for this student."
        //
        // The training plan is the authoritative source of which courses belong to a student.
        // For students not on any training plan, fall back to enrolments without status filter.
        if (
            $DB->get_manager()->table_exists('block_trainingplan_userseq') &&
            $DB->count_records('block_trainingplan_userseq', ['userid' => $userid]) > 0
        ) {
            $sql = "SELECT DISTINCT c.id,
                           c.fullname,
                           c.shortname,
                           c.visible
                      FROM {block_trainingplan_userseq} us
                      JOIN {course} c ON c.id = us.courseid
                     WHERE us.userid = :userid
                  ORDER BY us.orderindex, c.fullname ASC";

            $records = $DB->get_records_sql($sql, ['userid' => $userid]);
        } else {
            // Fallback for students not on a training plan: all enrolments, no status filter.
            $sql = "SELECT DISTINCT c.id,
                           c.fullname,
                           c.shortname,
                           c.visible
                      FROM {course} c
                      JOIN {enrol} e ON e.courseid = c.id AND e.status = 0
                      JOIN {user_enrolments} ue ON ue.enrolid = e.id AND ue.userid = :userid
                     WHERE c.id <> :siteid
                  ORDER BY c.fullname ASC";

            $records = $DB->get_records_sql($sql, [
                'userid' => $userid,
                'siteid' => SITEID,
            ]);
        }

        $courses = [];

        foreach ($records as $record) {
            $coursecontext = context_course::instance($record->id, IGNORE_MISSING);

            $courses[] = [
                'id'        => (int)$record->id,
                'fullname'  => format_string($record->fullname, true, ['context' => $coursecontext]),
                'shortname' => format_string($record->shortname, true, ['context' => $coursecontext]),
                'visible'   => (int)$record->visible,
            ];
        }

        return $courses;
    }

    /**
     * Execute returns.
     *
     * @return external_multiple_structure
     */
    public static function execute_returns(): external_multiple_structure {
        return new external_multiple_structure(
            new external_single_structure([
                'id' => new external_value(PARAM_INT, 'Course ID'),
                'fullname' => new external_value(PARAM_TEXT, 'Course full name'),
                'shortname' => new external_value(PARAM_TEXT, 'Course short name'),
                'visible' => new external_value(PARAM_INT, 'Course visibility'),
            ])
        );
    }
}
