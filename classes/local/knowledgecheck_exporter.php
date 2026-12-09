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
 * Knowledge check evidence PDF exporter.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class knowledgecheck_exporter {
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

        if (!$DB->get_manager()->table_exists('knowledgecheck_attempts')) {
            throw new \moodle_exception(
                'errorexportfailed',
                'local_student_export',
                '',
                null,
                'Knowledge check attempts table was not found.'
            );
        }

        $knowledgecheck = $DB->get_record('knowledgecheck', [
        'id' => $cm->instance,
        'course' => $course->id,
        ], '*', MUST_EXIST);

        $attempts = $DB->get_records_sql(
            "SELECT kca.*
           FROM {knowledgecheck_attempts} kca
          WHERE kca.knowledgecheckid = :knowledgecheckid
            AND kca.userid = :userid
            AND kca.status = :completed
       ORDER BY kca.timeended ASC, kca.id ASC",
            [
            'knowledgecheckid' => $knowledgecheck->id,
            'userid' => $user->id,
            'completed' => 1,
            ]
        );

        if (!$attempts) {
            throw new \moodle_exception(
                'errorexportfailed',
                'local_student_export',
                '',
                null,
                'No completed knowledge check attempts found for this student.'
            );
        }

        $attemptsummary = self::get_attempt_summary($knowledgecheck->id, $user->id);
        $attemptblocks = [];

        foreach ($attempts as $attempt) {
            $questions = self::get_question_evidence($knowledgecheck, $attempt, $modulecontext);

            $attemptblocks[] = [
            'attempt' => $attempt,
            'questions' => $questions,
            'score' => self::calculate_score($questions),
            ];
        }

        $timeline = self::get_activity_timeline($user->id, $course->id, $cm->id);

        $firstattempt = null;
        $lastattempt = null;

        if (!empty($attemptblocks)) {
            $firstblock = reset($attemptblocks);
            $lastblock = end($attemptblocks);

            $firstattempt = $firstblock['attempt'];
            $lastattempt = $lastblock['attempt'];

            reset($attemptblocks);
        }

        $commenced = '-';
        $submitted = '-';
        $assessed = '-';

        if ($firstattempt && !empty($firstattempt->timestarted)) {
            $commenced = userdate((int)$firstattempt->timestarted);
        }

        if ($lastattempt && !empty($lastattempt->timeended)) {
            $submitted = userdate((int)$lastattempt->timeended);
            $assessed = userdate((int)$lastattempt->timeended);
        }

        $headerdata = [
        'student' => fullname($user),
        'school' => $course->fullname,
        'intake' => $course->shortname,
        'activity' => $knowledgecheck->name,
        'revision' => '1',
        'attemptnumber' => (string)count($attemptblocks),
        'status' => 'Completed',
        'organisation' => format_string($SITE->fullname),
        'commenced' => $commenced,
        'submitted' => $submitted,
        'assessed' => $assessed,
        'assessedby' => 'Auto-marked',
        'informationtitle' => $knowledgecheck->name,
        ];

        $pdf = new \pdf('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->SetCreator('Moodle local_student_export');
        $pdf->SetAuthor('Moodle');
        $pdf->SetTitle('Knowledge Check Assessment Evidence');
        $pdf->SetSubject('Assessment evidence');
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();

        $html = pdf_layout::activity_record_header_html($headerdata) .
        self::pdf_html($user, $course, $knowledgecheck, $attemptblocks, $timeline, $attemptsummary);

        $pdf->writeHTML($html, true, false, true, false, '');

        $safeuser = clean_param(fullname($user), PARAM_FILE);
        $safeactivity = clean_param($knowledgecheck->name, PARAM_FILE);
        $filename = $safeuser . '-' . $safeactivity . '-knowledgecheck-evidence.pdf';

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
                'Knowledge check PDF file was created empty.'
            );
        }

        return $pdfpath;
    }

    /**
     * Download knowledge check evidence PDF.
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
     * Get question evidence for a knowledge check attempt.
     *
     * @param \stdClass $knowledgecheck
     * @param \stdClass $attempt
     * @param \context_module $modulecontext
     * @return array
     */
    private static function get_question_evidence(
        \stdClass $knowledgecheck,
        \stdClass $attempt,
        \context_module $modulecontext
    ): array {
        global $DB, $SITE;

        $records = $DB->get_records('knowledgecheck_questions', [
            'knowledgecheckid' => $knowledgecheck->id,
        ], 'questionnumber ASC');

        $answers = self::decode_answers($attempt->answers);

        $questions = [];

        foreach ($records as $question) {
            $questionnumber = (int)$question->questionnumber;
            $selectedanswer = self::get_selected_answer_number($answers, $questionnumber, $question->id);
            $correctanswer = (int)$question->correctanswer;

            $selectedtext = self::get_answer_text($question, $selectedanswer, $modulecontext);
            $correcttext = self::get_answer_text($question, $correctanswer, $modulecontext);
            $feedback = self::get_feedback_text($question, $selectedanswer, $modulecontext);

            $iscorrect = $selectedanswer > 0 && $selectedanswer === $correctanswer;

            $questions[] = [
                'questionnumber' => $questionnumber,
                'questiontext' => format_text($question->questiontext, $question->questiontextformat, [
                    'context' => $modulecontext,
                ]),
                'selectedanswer' => $selectedanswer,
                'selectedtext' => $selectedtext,
                'correctanswer' => $correctanswer,
                'correcttext' => $correcttext,
                'marksawarded' => $iscorrect ? '1.00 / 1.00' : '0.00 / 1.00',
                'feedback' => $feedback,
                'iscorrect' => $iscorrect,
            ];
        }

        return $questions;
    }
    /**
     * Get attempt summary for a user on a knowledge check.
     *
     * @param int $knowledgecheckid
     * @param int $userid
     * @return array
     */
    private static function get_attempt_summary(int $knowledgecheckid, int $userid): array {
        global $DB, $SITE;

        $totalattempts = 0;
        $completedattempts = 0;
        $inprogressattempts = 0;
        $extraattempts = 0;

        if ($DB->get_manager()->table_exists('knowledgecheck_attempts')) {
            $totalattempts = (int)$DB->count_records('knowledgecheck_attempts', [
            'knowledgecheckid' => $knowledgecheckid,
            'userid' => $userid,
            ]);

            $completedattempts = (int)$DB->count_records('knowledgecheck_attempts', [
                'knowledgecheckid' => $knowledgecheckid,
                'userid' => $userid,
                'status' => 1,
            ]);

            $inprogressattempts = (int)$DB->count_records('knowledgecheck_attempts', [
                'knowledgecheckid' => $knowledgecheckid,
                'userid' => $userid,
                'status' => 0,
            ]);
        }

        if ($DB->get_manager()->table_exists('knowledgecheck_overrides')) {
            $override = $DB->get_record('knowledgecheck_overrides', [
            'knowledgecheckid' => $knowledgecheckid,
            'userid' => $userid,
            ]);

            if ($override && isset($override->extraattempts)) {
                $extraattempts = (int)$override->extraattempts;
            }
        }

        return [
        'totalattempts' => $totalattempts,
        'completedattempts' => $completedattempts,
        'inprogressattempts' => $inprogressattempts,
        'extraattempts' => $extraattempts,
        ];
    }

    /**
     * Decode attempt answers JSON.
     *
     * @param string|null $answersjson
     * @return array
     */
    private static function decode_answers(?string $answersjson): array {
        if (trim((string)$answersjson) === '') {
            return [];
        }

        $decoded = json_decode($answersjson, true);

        if (!is_array($decoded)) {
            return [];
        }

        return $decoded;
    }

    /**
     * Get selected answer number from flexible JSON formats.
     *
     * @param array $answers
     * @param int $questionnumber
     * @param int $questionid
     * @return int
     */
    private static function get_selected_answer_number(array $answers, int $questionnumber, int $questionid): int {
        $keys = [
            $questionnumber,
            (string)$questionnumber,
            $questionid,
            (string)$questionid,
            'q' . $questionnumber,
            'question' . $questionnumber,
            'question_' . $questionnumber,
        ];

        foreach ($keys as $key) {
            if (array_key_exists($key, $answers)) {
                return self::normalise_answer_value($answers[$key]);
            }
        }

        foreach ($answers as $item) {
            if (!is_array($item)) {
                continue;
            }

            $matchesnumber = isset($item['questionnumber']) && (int)$item['questionnumber'] === $questionnumber;
            $matchesid = isset($item['questionid']) && (int)$item['questionid'] === $questionid;

            if ($matchesnumber || $matchesid) {
                foreach (['answer', 'selectedanswer', 'selected', 'value'] as $field) {
                    if (isset($item[$field])) {
                        return self::normalise_answer_value($item[$field]);
                    }
                }
            }
        }

        return 0;
    }

    /**
     * Normalise answer value to answer number 1-4.
     *
     * @param mixed $value
     * @return int
     */
    private static function normalise_answer_value($value): int {
        if (is_array($value)) {
            foreach (['answer', 'selectedanswer', 'selected', 'value'] as $field) {
                if (isset($value[$field])) {
                    return self::normalise_answer_value($value[$field]);
                }
            }

            return 0;
        }

        if (is_numeric($value)) {
            $answer = (int)$value;
            return ($answer >= 1 && $answer <= 4) ? $answer : 0;
        }

        $value = trim((string)$value);

        if (preg_match('/^[1-4]$/', $value)) {
            return (int)$value;
        }

        return 0;
    }

    /**
     * Get answer text by answer number.
     *
     * @param \stdClass $question
     * @param int $answernumber
     * @param \context_module $modulecontext
     * @return string
     */
    private static function get_answer_text(
        \stdClass $question,
        int $answernumber,
        \context_module $modulecontext
    ): string {
        if ($answernumber < 1 || $answernumber > 4) {
            return '-';
        }

        $field = 'answer' . $answernumber;
        $formatfield = 'answer' . $answernumber . 'format';

        if (empty($question->{$field})) {
            return '-';
        }

        return format_text($question->{$field}, $question->{$formatfield}, [
            'context' => $modulecontext,
        ]);
    }

    /**
     * Get feedback text for selected answer.
     *
     * @param \stdClass $question
     * @param int $answernumber
     * @param \context_module $modulecontext
     * @return string
     */
    private static function get_feedback_text(
        \stdClass $question,
        int $answernumber,
        \context_module $modulecontext
    ): string {
        if ($answernumber < 1 || $answernumber > 4) {
            return '-';
        }

        $field = 'feedback' . $answernumber;
        $formatfield = 'feedback' . $answernumber . 'format';

        if (empty($question->{$field})) {
            return '-';
        }

        return format_text($question->{$field}, $question->{$formatfield}, [
            'context' => $modulecontext,
        ]);
    }

    /**
     * Get timeline logs.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $cmid
     * @return array
     */
    private static function get_activity_timeline(int $userid, int $courseid, int $cmid): array {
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
           ORDER BY timecreated ASC, id ASC",
            [
                'userid' => $userid,
                'courseid' => $courseid,
                'contextmodule' => CONTEXT_MODULE,
                'cmid' => $cmid,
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
     * Pdf html.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     * @param \stdClass $knowledgecheck
     * @param array $attemptblocks
     * @param array $timeline
     * @param array $attemptsummary
     * @return string
     */
    private static function pdf_html(
        \stdClass $user,
        \stdClass $course,
        \stdClass $knowledgecheck,
        array $attemptblocks,
        array $timeline,
        array $attemptsummary
    ): string {
        $baseattempts = isset($knowledgecheck->maxattempts) ? (int)$knowledgecheck->maxattempts : 0;
        $extraattempts = $attemptsummary['extraattempts'] ?? 0;
        $totalusedattempts = $attemptsummary['totalattempts'] ?? 0;
        $completedattempts = $attemptsummary['completedattempts'] ?? 0;
        $inprogressattempts = $attemptsummary['inprogressattempts'] ?? 0;

        $allowedattemptsdisplay = $baseattempts === 0
        ? 'Unlimited'
        : (string)($baseattempts + $extraattempts);

        $latestscore = '-';
        if (!empty($attemptblocks)) {
            $lastblock = end($attemptblocks);
            $latestscore = $lastblock['score']['awarded'] . ' / ' . $lastblock['score']['total'];
            reset($attemptblocks);
        }

        $attemptshtml = '';
        $attemptnumber = 1;

        foreach ($attemptblocks as $block) {
            $attempt = $block['attempt'];
            $questions = $block['questions'];
            $score = $block['score'];

            $started = !empty($attempt->timestarted) ? userdate((int)$attempt->timestarted) : '-';
            $finished = !empty($attempt->timeended) ? userdate((int)$attempt->timeended) : '-';

            $timetaken = '-';
            if (!empty($attempt->timestarted) && !empty($attempt->timeended)) {
                $timetaken = format_time((int)$attempt->timeended - (int)$attempt->timestarted);
            }

            $attemptshtml .= '
            <h2>Attempt ' . $attemptnumber . '</h2>
            <table border="1" cellpadding="5">
                <tr><th width="30%">Attempt Record ID</th><td width="70%">' . s($attempt->id) . '</td></tr>
                <tr><th>Status</th><td>Completed</td></tr>
                <tr><th>Start Time</th><td>' . s($started) . '</td></tr>
                <tr><th>End Time</th><td>' . s($finished) . '</td></tr>
                <tr><th>Time Taken</th><td>' . s($timetaken) . '</td></tr>
                <tr><th>Score</th><td>' . s($score['awarded'] . ' / ' . $score['total']) . '</td></tr>
            </table>

            <h3>Attempt ' . $attemptnumber . ' - Question and Answer Evidence</h3>
            ' . self::questions_html($questions) . '
        ';

            $attemptnumber++;
        }

        return '
    <h2>Knowledge Check Evidence Summary</h2>
    <table border="1" cellpadding="5">
            <tr><th width="30%">Student Full Name</th><td width="70%">' . s(fullname($user)) . '</td></tr>
            <tr><th>Email</th><td>' . s($user->email) . '</td></tr>
            <tr><th>Course Name</th><td>' . s($course->fullname) . '</td></tr>
            <tr><th>Activity Name</th><td>' . s($knowledgecheck->name) . '</td></tr>
            <tr><th>Latest Completed Score</th><td>' . s($latestscore) . '</td></tr>
            <tr><th>Passing Grade</th><td>' . s((string)$knowledgecheck->passinggrade) . '%</td></tr>
        </table>

        <h2>Attempt Summary</h2>
        <table border="1" cellpadding="5">
            <tr><th width="30%">Total Attempts Used</th><td width="70%">' . s((string)$totalusedattempts) . '</td></tr>
            <tr><th>Completed Attempts</th><td>' . s((string)$completedattempts) . '</td></tr>
            <tr><th>In Progress Attempts</th><td>' . s((string)$inprogressattempts) . '</td></tr>
            <tr><th>Base Attempt Limit</th><td>' . s((string)$baseattempts) . '</td></tr>
            <tr><th>Extra Attempts Granted</th><td>' . s((string)$extraattempts) . '</td></tr>
            <tr><th>Total Allowed Attempts</th><td>' . s($allowedattemptsdisplay) . '</td></tr>
        </table>

        ' . $attemptshtml . '

        <h2>Timeline</h2>
        ' . self::timeline_html($timeline) . '

        <p><em>Generated by Moodle local_student_export.</em></p>
    ';
    }
    /**
     * Calculate score.
     *
     * @param array $questions
     * @return array
     */
    private static function calculate_score(array $questions): array {
        $awarded = 0;
        $total = count($questions);

        foreach ($questions as $question) {
            if (!empty($question['iscorrect'])) {
                $awarded++;
            }
        }

        return [
            'awarded' => format_float($awarded, 2),
            'total' => format_float($total, 2),
        ];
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
                <h3>Question ' . s($question['questionnumber']) . '</h3>
                <table border="1" cellpadding="5">
                    <tr><th width="25%">Question Prompt</th><td width="75%">' . $question['questiontext'] . '</td></tr>
                    <tr><th>Student Response</th><td>' . $question['selectedtext'] . '</td></tr>
                    <tr><th>Correct Answer</th><td>' . $question['correcttext'] . '</td></tr>
                    <tr><th>Marks Awarded</th><td>' . s($question['marksawarded']) . '</td></tr>
                    <tr><th>Educator Feedback</th><td>' . $question['feedback'] . '</td></tr>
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
}
