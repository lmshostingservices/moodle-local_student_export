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
 * Assignment evidence ZIP exporter.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assignment_exporter {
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
        global $DB;

        $assignment = $DB->get_record('assign', [
        'id' => $cm->instance,
        'course' => $course->id,
        ], '*', MUST_EXIST);

        $submission = $DB->get_record('assign_submission', [
        'assignment' => $assignment->id,
        'userid' => $user->id,
        'latest' => 1,
        ], '*', MUST_EXIST);

        $grade = $DB->get_record('assign_grades', [
        'assignment' => $assignment->id,
        'userid' => $user->id,
        'attemptnumber' => $submission->attemptnumber,
        ]) ?: null;

        $grader = null;
        if ($grade && !empty($grade->grader)) {
            $grader = $DB->get_record('user', [
            'id' => $grade->grader,
            'deleted' => 0,
            ]) ?: null;
        }

        $manifest = [];
        $onlinetext = self::get_online_text_submission($assignment, $submission, $modulecontext);
        $filecount = self::count_submission_files($modulecontext, $submission);
        $tempdir = make_request_directory();

        if ($filecount === 0 && $onlinetext !== '') {
            return self::create_cover_sheet(
                $user,
                $course,
                $assignment,
                $submission,
                $grade,
                $grader,
                $manifest,
                $tempdir,
                $onlinetext
            );
        }

        $zip = new \ZipArchive();

        $safeuser = clean_param(fullname($user), PARAM_FILE);
        $safeactivity = clean_param($assignment->name, PARAM_FILE);
        $zipname = $safeuser . '-' . $safeactivity . '-evidence.zip';
        $zippath = $tempdir . '/' . $zipname;

        if ($zip->open($zippath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new \moodle_exception('errorexportfailed', 'local_student_export', '', null, 'Could not create ZIP file.');
        }

        $entriesadded = self::add_submission_files($zip, $modulecontext, $submission, $manifest);

        $coverpath = self::create_cover_sheet(
            $user,
            $course,
            $assignment,
            $submission,
            $grade,
            $grader,
            $manifest,
            $tempdir,
            $onlinetext
        );

        if (!is_readable($coverpath)) {
            $zip->close();
            throw new \moodle_exception('errorexportfailed', 'local_student_export', '', null, 'Cover PDF was not created.');
        }

        if (!$zip->addFile($coverpath, 'compliance-cover-sheet.pdf')) {
            $zip->close();
            throw new \moodle_exception('errorexportfailed', 'local_student_export', '', null, 'Could not add cover PDF to ZIP.');
        }

        $entriesadded++;

        $finalmarkingsheet = self::find_final_marking_sheet($user, $course, $modulecontext);
        if ($finalmarkingsheet && is_readable($finalmarkingsheet)) {
            if ($zip->addFile($finalmarkingsheet, 'final-marking-sheet.pdf')) {
                $entriesadded++;
            }
        }

        if ($entriesadded === 0) {
            $zip->close();
            throw new \moodle_exception('errorexportfailed', 'local_student_export', '', null, 'ZIP contains no files.');
        }

        $zip->close();
        clearstatcache(true, $zippath);

        if (!file_exists($zippath) || filesize($zippath) <= 0) {
            throw new \moodle_exception('errorexportfailed', 'local_student_export', '', null, 'ZIP file was created empty.');
        }

        return $zippath;
    }

    /**
     * Download assignment evidence ZIP.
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
        $extension = strtolower(pathinfo($filepath, PATHINFO_EXTENSION));
        $mimetype = ($extension === 'pdf') ? 'application/pdf' : 'application/zip';

        send_file($filepath, $filename, 0, 0, false, $forcedownload, $mimetype);
    }

    /**
     * Add assignment uploaded files.
     *
     * @param \ZipArchive $zip
     * @param \context_module $modulecontext
     * @param \stdClass $submission
     * @param array $manifest
     * @return int
     */
    private static function add_submission_files(
        \ZipArchive $zip,
        \context_module $modulecontext,
        \stdClass $submission,
        array &$manifest
    ): int {
        $fs = get_file_storage();
        $entriesadded = 0;

        $files = $fs->get_area_files(
            $modulecontext->id,
            'assignsubmission_file',
            'submission_files',
            $submission->id,
            'filename',
            false
        );

        foreach ($files as $file) {
            if ($file->is_directory()) {
                continue;
            }

            $filename = $file->get_filename();
            $filepath = trim($file->get_filepath(), '/');

            $zipinternalpath = 'student-files/';
            if ($filepath !== '') {
                $zipinternalpath .= $filepath . '/';
            }
            $zipinternalpath .= $filename;

            if ($zip->addFromString($zipinternalpath, $file->get_content()) === false) {
                continue;
            }

            $entriesadded++;

            $manifest[] = [
                'filename' => $filename,
                'path' => $zipinternalpath,
                'filesize' => $file->get_filesize(),
                'timemodified' => $file->get_timemodified(),
            ];
        }

        return $entriesadded;
    }

    /**
     * Create assignment cover sheet PDF.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     * @param \stdClass $assignment
     * @param \stdClass $submission
     * @param \stdClass|null $grade
     * @param \stdClass|null $grader
     * @param array $manifest
     * @param string $tempdir
     * @param string $onlinetext
     * @return string
     */
    private static function create_cover_sheet(
        \stdClass $user,
        \stdClass $course,
        \stdClass $assignment,
        \stdClass $submission,
        ?\stdClass $grade,
        ?\stdClass $grader,
        array $manifest,
        string $tempdir,
        string $onlinetext = ''
    ): string {
        global $SITE;
        $pdf = new \pdf('P', 'mm', 'A4', true, 'UTF-8', false);

        $pdf->SetCreator('Moodle local_student_export');
        $pdf->SetAuthor('Moodle');
        $pdf->SetTitle('Assignment Evidence Cover Sheet');
        $pdf->SetSubject('Assessment evidence');
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();
        $gradername = $grader ? fullname($grader) : 'Not graded';
        $submittedtime = !empty($submission->timemodified) ? userdate($submission->timemodified) : '-';
        $assessedtime = (!empty($grade) && !empty($grade->timemodified)) ? userdate($grade->timemodified) : '-';

        $headerdata = [
            'student' => fullname($user),
            'school' => $course->fullname,
            'intake' => $course->shortname,
            'activity' => $assignment->name,
            'revision' => '1',
            'attemptnumber' => isset($submission->attemptnumber) ? (string)($submission->attemptnumber + 1) : '1',
            'status' => !empty($submission->status) ? ucfirst($submission->status) : 'Submitted',
            'organisation' => format_string($SITE->fullname),
            'commenced' => $submittedtime,
            'submitted' => $submittedtime,
            'assessed' => $assessedtime,
            'assessedby' => $gradername,
            'informationtitle' => $assignment->name,
        ];

        $html = pdf_layout::activity_record_header_html($headerdata) .
            self::cover_sheet_html($user, $course, $assignment, $submission, $grade, $grader, $manifest, $onlinetext);

        $pdf->writeHTML(
            $html,
            true,
            false,
            true,
            false,
            ''
        );

        $coverpath = $tempdir . '/compliance-cover-sheet.pdf';
        $pdf->Output($coverpath, 'F');
        clearstatcache(true, $coverpath);

        return $coverpath;
    }

    /**
     * Build cover sheet HTML.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     * @param \stdClass $assignment
     * @param \stdClass $submission
     * @param \stdClass|null $grade
     * @param \stdClass|null $grader
     * @param array $manifest
     * @param string $onlinetext
     * @return string
     */
    private static function cover_sheet_html(
        \stdClass $user,
        \stdClass $course,
        \stdClass $assignment,
        \stdClass $submission,
        ?\stdClass $grade,
        ?\stdClass $grader,
        array $manifest,
        string $onlinetext = ''
    ): string {
        $gradername = $grader ? fullname($grader) : 'Not graded';
        $gradestr = '-';

        if ($grade && isset($grade->grade) && (float)$grade->grade >= 0) {
            $gradestr = format_float((float)$grade->grade, 2);
        }

        $submitted = !empty($submission->timemodified) ? userdate($submission->timemodified) : '-';
        $feedback = self::get_feedback_text($assignment, $grade);
        $manifestrows = self::manifest_rows($manifest);
        $onlinetextsection = '';

        if (trim($onlinetext) !== '') {
            $onlinetextsection = '
                <h2>Online Text Submission</h2>
                <div border="1" cellpadding="5">
                    ' . $onlinetext . '
                </div>
            ';
        }

        return '
        <h2>Assessment Evidence Cover Sheet</h2>
        <h2>Student</h2>
            <table border="1" cellpadding="5">
                <tr><th width="30%">Full name</th><td width="70%">' . s(fullname($user)) . '</td></tr>
                <tr><th>Email</th><td>' . s($user->email) . '</td></tr>
            </table>

            <h2>Assessment</h2>
            <table border="1" cellpadding="5">
                <tr><th width="30%">Course</th><td width="70%">' . s($course->fullname) . '</td></tr>
                <tr><th>Assignment</th><td>' . s($assignment->name) . '</td></tr>
                <tr><th>Submission status</th><td>' . s($submission->status) . '</td></tr>
                <tr><th>Submitted</th><td>' . s($submitted) . '</td></tr>
                <tr><th>Grade</th><td>' . s($gradestr) . '</td></tr>
                <tr><th>Grader</th><td>' . s($gradername) . '</td></tr>
            </table>

            <h2>Grader Feedback</h2>
            <div border="1" cellpadding="5">' . $feedback . '</div>
            ' . $onlinetextsection . '
            <h2>Uploaded File Manifest</h2>
            <table border="1" cellpadding="5">
                <tr>
                    <th width="25%">Filename</th>
                    <th width="35%">ZIP path</th>
                    <th width="15%">Size</th>
                    <th width="25%">Modified</th>
                </tr>
                ' . $manifestrows . '
            </table>

            <p><em>Generated by Moodle local_student_export.</em></p>
        ';
    }

    /**
     * Build manifest table rows.
     *
     * @param array $manifest
     * @return string
     */
    private static function manifest_rows(array $manifest): string {
        if (empty($manifest)) {
            return '<tr><td colspan="4">No uploaded files found for this submission.</td></tr>';
        }

        $rows = '';

        foreach ($manifest as $item) {
            $rows .= '<tr>';
            $rows .= '<td>' . s($item['filename']) . '</td>';
            $rows .= '<td>' . s($item['path']) . '</td>';
            $rows .= '<td>' . display_size($item['filesize']) . '</td>';
            $rows .= '<td>' . userdate($item['timemodified']) . '</td>';
            $rows .= '</tr>';
        }

        return $rows;
    }

    /**
     * Get assignment feedback text.
     *
     * @param \stdClass $assignment
     * @param \stdClass|null $grade
     * @return string
     */
    private static function get_feedback_text(\stdClass $assignment, ?\stdClass $grade): string {
        global $DB, $SITE;

        if (!$grade) {
            return 'No grade record found.';
        }

        if (!$DB->get_manager()->table_exists('assignfeedback_comments')) {
            return 'Feedback comments plugin table not found.';
        }

        $feedback = $DB->get_record('assignfeedback_comments', [
            'assignment' => $assignment->id,
            'grade' => $grade->id,
        ]);

        if (!$feedback || empty($feedback->commenttext)) {
            return 'No feedback text found.';
        }

        return format_text($feedback->commenttext, $feedback->commentformat);
    }

    /**
     * Future-proof hook for local_finalmarkingsheet integration.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     * @param \context_module $modulecontext
     * @return string|null
     */
    private static function find_final_marking_sheet(
        \stdClass $user,
        \stdClass $course,
        \context_module $modulecontext
    ): ?string {
        $fs = get_file_storage();

        $files = $fs->get_area_files(
            $modulecontext->id,
            'local_finalmarkingsheet',
            'final_marking_sheet',
            $user->id,
            'timemodified DESC',
            false
        );

        foreach ($files as $file) {
            if ($file->is_directory()) {
                continue;
            }

            $tempdir = make_request_directory();
            $path = $tempdir . '/final-marking-sheet-' . clean_param($file->get_filename(), PARAM_FILE);
            $file->copy_content_to($path);

            return $path;
        }

        return null;
    }
    /**
     * Count uploaded assignment submission files.
     *
     * @param \context_module $modulecontext
     * @param \stdClass $submission
     * @return int
     */
    private static function count_submission_files(
        \context_module $modulecontext,
        \stdClass $submission
    ): int {
        $fs = get_file_storage();

        $files = $fs->get_area_files(
            $modulecontext->id,
            'assignsubmission_file',
            'submission_files',
            $submission->id,
            'filename',
            false
        );

        $count = 0;

        foreach ($files as $file) {
            if (!$file->is_directory()) {
                $count++;
            }
        }

        return $count;
    }

    /**
     * Get online text assignment submission HTML.
     *
     * @param \stdClass $assignment
     * @param \stdClass $submission
     * @param \context_module $modulecontext
     * @return string
     */
    private static function get_online_text_submission(
        \stdClass $assignment,
        \stdClass $submission,
        \context_module $modulecontext
    ): string {
        global $DB, $SITE;

        if (!$DB->get_manager()->table_exists('assignsubmission_onlinetext')) {
            return '';
        }

        $record = $DB->get_record('assignsubmission_onlinetext', [
        'assignment' => $assignment->id,
        'submission' => $submission->id,
        ]);

        if (!$record || trim((string)$record->onlinetext) === '') {
            return '';
        }

        return format_text($record->onlinetext, $record->onlineformat, [
        'context' => $modulecontext,
        ]);
    }
}
