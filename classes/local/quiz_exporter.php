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

namespace local_student_export\local;

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/filelib.php');
require_once($CFG->libdir . '/pdflib.php');
require_once(__DIR__ . '/pdf_layout.php');

/**
 * Quiz evidence PDF exporter.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_exporter {
    /**
     * Generate file.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     * @param \stdClass $cm
     * @param \context_module $modulecontext
     * @return string
     */
    public static function generate_file(
        \stdClass $user,
        \stdClass $course,
        \stdClass $cm,
        \context_module $modulecontext
    ): string {
        global $DB, $SITE;

        $quiz = $DB->get_record('quiz', [
        'id' => $cm->instance,
        'course' => $course->id,
        ], '*', MUST_EXIST);

        $attempt = $DB->get_record_sql(
            "SELECT qa.*
           FROM {quiz_attempts} qa
          WHERE qa.quiz = :quizid
            AND qa.userid = :userid
            AND qa.state = :state
       ORDER BY qa.preview ASC, qa.timefinish DESC, qa.attempt DESC",
            [
            'quizid' => $quiz->id,
            'userid' => $user->id,
            'state' => 'finished',
            ],
            IGNORE_MULTIPLE
        );

        if (!$attempt) {
            throw new \moodle_exception(
                'errorexportfailed',
                'local_student_export',
                '',
                null,
                'No finished quiz attempt found for this student.'
            );
        }

        $quizgrade = $DB->get_record('quiz_grades', [
        'quiz' => $quiz->id,
        'userid' => $user->id,
        ]);

        $questions = self::get_question_evidence((int)$attempt->uniqueid);
        $timeline = self::get_activity_timeline($user->id, $course->id, $cm->id, 'mod_quiz');

        $headerdata = [
        'student' => fullname($user),
        'school' => $course->fullname,
        'intake' => $course->shortname,
        'activity' => $quiz->name,
        'revision' => '1',
        'attemptnumber' => !empty($attempt->attempt) ? (string)$attempt->attempt : '1',
        'status' => 'Completed',
        'organisation' => format_string($SITE->fullname),
        'commenced' => !empty($attempt->timestart) ? userdate((int)$attempt->timestart) : '-',
        'submitted' => !empty($attempt->timefinish) ? userdate((int)$attempt->timefinish) : '-',
        'assessed' => !empty($attempt->timefinish) ? userdate((int)$attempt->timefinish) : '-',
        'assessedby' => 'Auto-marked',
        'informationtitle' => $quiz->name,
        ];

        $pdf = new \pdf('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Moodle local_student_export');
        $pdf->SetAuthor('Moodle');
        $pdf->SetTitle('Quiz Assessment Evidence');
        $pdf->SetSubject('Assessment evidence');
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();

        $html = pdf_layout::activity_record_header_html($headerdata) .
        self::pdf_html($user, $course, $quiz, $attempt, $quizgrade, $questions, $timeline);

        $pdf->writeHTML($html, true, false, true, false, '');

        $safeuser = clean_param(fullname($user), PARAM_FILE);
        $safeactivity = clean_param($quiz->name, PARAM_FILE);
        $filename = $safeuser . '-' . $safeactivity . '-quiz-evidence.pdf';

        $tempdir = make_request_directory();
        $pdfpath = $tempdir . '/' . $filename;

        $pdf->Output($pdfpath, 'F');
        clearstatcache(true, $pdfpath);

        if (!file_exists($pdfpath) || filesize($pdfpath) <= 0) {
            throw new \moodle_exception(
                'errorexportfailed',
                'local_student_export',
                '',
                null,
                'Quiz PDF file was created empty.'
            );
        }

        return $pdfpath;
    }

    /**
     * Download quiz evidence PDF.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     * @param \stdClass $cm
     * @param \context_module $modulecontext
     * @param string $mode
     */
    public static function download(
        \stdClass $user,
        \stdClass $course,
        \stdClass $cm,
        \context_module $modulecontext,
        string $mode = 'download'
    ): void {
        $filepath = self::generate_file($user, $course, $cm, $modulecontext);

        $filename = basename($filepath);
        $forcedownload = ($mode !== 'view');
        send_file($filepath, $filename, 0, 0, false, $forcedownload, 'application/pdf');
    }

    /**
     * Get granular question evidence.
     *
     * @param int $questionusageid
     * @return array
     */
    private static function get_question_evidence(int $questionusageid): array {
        global $DB, $SITE;
        $sql = "SELECT qa.id AS questionattemptid,
                       qa.slot,
                       qa.maxmark,
                       qa.questionsummary,
                       qa.rightanswer,
                       qa.responsesummary,
                       latest.state,
                       latest.fraction
                  FROM {question_attempts} qa
             LEFT JOIN (
                       SELECT qas.questionattemptid,
                              qas.state,
                              qas.fraction
                         FROM {question_attempt_steps} qas
                         JOIN (
                                  SELECT questionattemptid,
                                         MAX(sequencenumber) AS maxseq
                                    FROM {question_attempt_steps}
                                GROUP BY questionattemptid
                              ) lateststep
                           ON lateststep.questionattemptid = qas.questionattemptid
                          AND lateststep.maxseq = qas.sequencenumber
                       ) latest
                    ON latest.questionattemptid = qa.id
                 WHERE qa.questionusageid = :questionusageid
              ORDER BY qa.slot ASC";

        $records = $DB->get_records_sql($sql, [
            'questionusageid' => $questionusageid,
        ]);

        if (!$records) {
            return [];
        }

        $feedbackmap = self::get_feedback_map(array_keys($records));
        $questions = [];

        foreach ($records as $record) {
            $marksawarded = '-';

            if ($record->fraction !== null && $record->maxmark !== null) {
                $marks = (float)$record->fraction * (float)$record->maxmark;
                $marksawarded = format_float($marks, 2) . ' / ' . format_float((float)$record->maxmark, 2);
            }

            $questions[] = [
                'slot' => (int)$record->slot,
                'prompt' => $record->questionsummary ?? '',
                'response' => $record->responsesummary ?? '',
                'correctanswer' => $record->rightanswer ?? '',
                'marksawarded' => $marksawarded,
                'feedback' => $feedbackmap[$record->questionattemptid] ?? '',
            ];
        }

        return $questions;
    }

    /**
     * Get educator/manual feedback comments.
     *
     * @param array $questionattemptids
     * @return array
     */
    private static function get_feedback_map(array $questionattemptids): array {
        global $DB, $SITE;

        if (empty($questionattemptids)) {
            return [];
        }

        [$insql, $params] = $DB->get_in_or_equal($questionattemptids, SQL_PARAMS_NAMED, 'qaid');

        $commentlike = $DB->sql_like('qasd.name', ':commentlike', false, false);
        $params['commentlike'] = '%comment%';

        $sql = "SELECT qasd.id,
                       qas.questionattemptid,
                       qas.sequencenumber,
                       qasd.name,
                       qasd.value
                  FROM {question_attempt_steps} qas
                  JOIN {question_attempt_step_data} qasd
                    ON qasd.attemptstepid = qas.id
                 WHERE qas.questionattemptid {$insql}
                   AND (
                        qasd.name = :commentname1
                        OR qasd.name = :commentname2
                        OR {$commentlike}
                   )
              ORDER BY qas.questionattemptid ASC,
                       qas.sequencenumber DESC,
                       qasd.id DESC";

        $params['commentname1'] = '-comment';
        $params['commentname2'] = 'comment';

        $records = $DB->get_records_sql($sql, $params);
        $feedback = [];

        foreach ($records as $record) {
            if (!isset($feedback[$record->questionattemptid]) && trim((string)$record->value) !== '') {
                $feedback[$record->questionattemptid] = $record->value;
            }
        }

        return $feedback;
    }

    /**
     * Get timeline logs.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $cmid
     * @param string $component
     * @return array
     */
    private static function get_activity_timeline(
        int $userid,
        int $courseid,
        int $cmid,
        string $component
    ): array {
        global $DB, $SITE;

        if (!$DB->get_manager()->table_exists('logstore_standard_log')) {
            return [];
        }

        $records = $DB->get_records_sql(
            "SELECT id,
                    timecreated,
                    eventname,
                    action,
                    target,
                    crud
               FROM {logstore_standard_log}
              WHERE userid = :userid
                AND courseid = :courseid
                AND contextlevel = :contextmodule
                AND contextinstanceid = :cmid
                AND component = :component
           ORDER BY timecreated ASC, id ASC",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'contextmodule' => CONTEXT_MODULE,
                'cmid' => $cmid,
                'component' => $component,
            ]
        );

        $timeline = [];

        foreach ($records as $record) {
            $timeline[] = [
                'timestr' => userdate((int)$record->timecreated),
                'eventname' => $record->eventname,
                'action' => $record->action,
                'target' => $record->target,
            ];
        }

        return $timeline;
    }

    /**
     * Build PDF HTML.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     * @param \stdClass $quiz
     * @param \stdClass $attempt
     * @param \stdClass|false|null $quizgrade
     * @param array $questions
     * @param array $timeline
     * @return string
     */
    private static function pdf_html(
        \stdClass $user,
        \stdClass $course,
        \stdClass $quiz,
        \stdClass $attempt,
        $quizgrade,
        array $questions,
        array $timeline
    ): string {
        $finalgrade = '-';

        if ($quizgrade && isset($quizgrade->grade)) {
            $finalgrade = format_float((float)$quizgrade->grade, 2) . ' / ' . format_float((float)$quiz->grade, 2);
        } else if (isset($attempt->sumgrades)) {
            $finalgrade = format_float((float)$attempt->sumgrades, 2) . ' raw marks';
        }

        $started = !empty($attempt->timestart) ? userdate((int)$attempt->timestart) : '-';
        $finished = !empty($attempt->timefinish) ? userdate((int)$attempt->timefinish) : '-';

        $timetaken = '-';
        if (!empty($attempt->timestart) && !empty($attempt->timefinish)) {
            $timetaken = format_time((int)$attempt->timefinish - (int)$attempt->timestart);
        }

        return '
        <h2>Quiz Evidence Summary</h2>
        <table border="1" cellpadding="5">
                <tr><th width="30%">Student Full Name</th><td width="70%">' . s(fullname($user)) . '</td></tr>
                <tr><th>Email</th><td>' . s($user->email) . '</td></tr>
                <tr><th>Course Name</th><td>' . s($course->fullname) . '</td></tr>
                <tr><th>Activity Name</th><td>' . s($quiz->name) . '</td></tr>
                <tr><th>Final Grade</th><td>' . s($finalgrade) . '</td></tr>
            </table>

            <h2>Attempt Metadata</h2>
            <table border="1" cellpadding="5">
                <tr><th width="30%">Attempt Number</th><td width="70%">' . s($attempt->attempt) . '</td></tr>
                <tr><th>Attempt Type</th><td>' . (!empty($attempt->preview) ? 'Preview attempt' : 'Student attempt') . '</td></tr>
                <tr><th>Start Time</th><td>' . s($started) . '</td></tr>
                <tr><th>End Time</th><td>' . s($finished) . '</td></tr>
                <tr><th>Time Taken</th><td>' . s($timetaken) . '</td></tr>
            </table>

            <h2>Granular Question and Answer Evidence</h2>
            ' . self::questions_html($questions) . '

            <h2>Timeline</h2>
            ' . self::timeline_html($timeline) . '

            <p><em>Generated by Moodle local_student_export.</em></p>
        ';
    }

    /**
     * Build questions HTML.
     *
     * @param array $questions
     * @return string
     */
    private static function questions_html(array $questions): string {
        if (empty($questions)) {
            return '<p>No question evidence found for this attempt.</p>';
        }

        $html = '';

        foreach ($questions as $question) {
            $html .= '
                <h3>Question ' . s($question['slot']) . '</h3>
                <table border="1" cellpadding="5">
                    <tr><th width="25%">Question Prompt</th><td width="75%">' . self::pdf_text($question['prompt']) . '</td></tr>
                    <tr><th>Student Response</th><td>' . self::pdf_text($question['response']) . '</td></tr>
                    <tr><th>Correct Answer</th><td>' . self::pdf_text($question['correctanswer']) . '</td></tr>
                    <tr><th>Marks Awarded</th><td>' . s($question['marksawarded']) . '</td></tr>
                    <tr><th>Educator Feedback</th><td>' . self::pdf_text($question['feedback'] ?: '-') . '</td></tr>
                </table>
                <br>
            ';
        }

        return $html;
    }

    /**
     * Build timeline HTML.
     *
     * @param array $timeline
     * @return string
     */
    private static function timeline_html(array $timeline): string {
        $rows = '';

        if (empty($timeline)) {
            $rows = '<tr><td colspan="4">No timeline log records found.</td></tr>';
        } else {
            foreach ($timeline as $event) {
                $rows .= '
                    <tr>
                        <td>' . s($event['timestr']) . '</td>
                        <td>' . s($event['action']) . '</td>
                        <td>' . s($event['target']) . '</td>
                        <td>' . s($event['eventname']) . '</td>
                    </tr>
                ';
            }
        }

        return '
            <table border="1" cellpadding="5">
                <tr>
                    <th width="25%">Timestamp</th>
                    <th width="15%">Action</th>
                    <th width="20%">Target</th>
                    <th width="40%">Event</th>
                </tr>
                ' . $rows . '
            </table>
        ';
    }

    /**
     * Format text for PDF.
     *
     * @param string|null $text
     * @return string
     */
    private static function pdf_text(?string $text): string {
        $text = trim((string)$text);

        if ($text === '') {
            return '-';
        }

        return nl2br(s($text));
    }
}
