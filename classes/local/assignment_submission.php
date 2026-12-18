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

namespace local_student_export\local;

/**
 * Finds the submission and grade that count for a student, through the assign API.
 *
 * For team submission assignments this is the team's submission, so the evidence of a
 * student who submitted as part of a group is exported too.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assignment_submission {
    /**
     * Build the assign object for a course module.
     *
     * @param \stdClass|\cm_info $cm Course module.
     * @param \stdClass $course Course.
     * @return \assign
     */
    public static function get_assign($cm, \stdClass $course): \assign {
        global $CFG;
        require_once($CFG->dirroot . '/mod/assign/locallib.php');

        $context = \context_module::instance($cm->id);
        return new \assign($context, $cm, $course);
    }

    /**
     * Get the latest submission that counts for a student: the team submission when the
     * assignment uses team submissions, otherwise the student's own.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Student id.
     * @return \stdClass|null
     */
    public static function get_submission(\assign $assign, int $userid): ?\stdClass {
        $instance = $assign->get_instance();

        if (!empty($instance->teamsubmission)) {
            $submission = $assign->get_group_submission($userid, 0, false);
        } else {
            $submission = $assign->get_user_submission($userid, false);
        }

        return $submission ?: null;
    }

    /**
     * Whether a submission has been submitted.
     *
     * @param \stdClass|null $submission Submission.
     * @return bool
     */
    public static function is_submitted(?\stdClass $submission): bool {
        if (!$submission) {
            return false;
        }

        return $submission->status === ASSIGN_SUBMISSION_STATUS_SUBMITTED;
    }

    /**
     * Get the student's grade for the attempt of a submission.
     *
     * @param \assign $assign Assignment.
     * @param int $userid Student id.
     * @param \stdClass $submission Submission.
     * @return \stdClass|null
     */
    public static function get_grade(\assign $assign, int $userid, \stdClass $submission): ?\stdClass {
        $grade = $assign->get_user_grade($userid, false, (int)$submission->attemptnumber);
        return $grade ?: null;
    }
}
