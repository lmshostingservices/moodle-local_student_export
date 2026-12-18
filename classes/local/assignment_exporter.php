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

defined('MOODLE_INTERNAL') || die();

require_once($CFG->libdir . '/filelib.php');
require_once($CFG->libdir . '/pdflib.php');

/**
 * Assignment evidence ZIP exporter.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class assignment_exporter {
    /**
     * Generate the evidence file: a cover sheet PDF, or a ZIP with the uploaded files.
     *
     * @param \stdClass $user
     * @param \stdClass $course
     * @param \stdClass $cm
     * @param \context_module $modulecontext
     * @return string Path of the generated file.
     */
    public static function generate_file(
        \stdClass $user,
        \stdClass $course,
        \stdClass $cm,
        \context_module $modulecontext
    ): string {
        global $DB;

        $assign = assignment_submission::get_assign($cm, $course);
        $assignment = $assign->get_instance();

        $submission = assignment_submission::get_submission($assign, (int)$user->id);
        if (!$submission) {
            throw new \moodle_exception('errornosubmission', 'local_student_export');
        }

        $grade = assignment_submission::get_grade($assign, (int)$user->id, $submission);

        $grader = null;
        if ($grade && !empty($grade->grader) && $grade->grader > 0) {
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
                $onlinetext,
                $modulecontext
            );
        }

        $zip = new \ZipArchive();

        $safeuser = clean_param(fullname($user), PARAM_FILE);
        $safeactivity = clean_param(format_string($assignment->name), PARAM_FILE);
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
            $onlinetext,
            $modulecontext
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

        $finalmarkingsheet = self::find_final_marking_sheet($user, $modulecontext);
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
     * Download assignment evidence.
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
        $entriesadded = 0;

        foreach (self::get_submission_files($modulecontext, $submission) as $file) {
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
     * @param \context_module $modulecontext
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
        string $onlinetext,
        \context_module $modulecontext
    ): string {
        global $SITE;

        $pdf = new \pdf('P', 'mm', 'A4', true, 'UTF-8', false);

        $pdf->SetCreator('Moodle local_student_export');
        $pdf->SetAuthor('Moodle');
        $pdf->SetTitle(get_string('pdfassigntitle', 'local_student_export'));
        $pdf->SetSubject(get_string('pdfsubject', 'local_student_export'));
        $pdf->SetMargins(15, 15, 15);
        $pdf->AddPage();

        $gradername = $grader ? fullname($grader) : get_string('notgraded', 'local_student_export');
        $submittedtime = !empty($submission->timemodified) ? userdate($submission->timemodified) : '-';
        $assessedtime = (!empty($grade) && !empty($grade->timemodified)) ? userdate($grade->timemodified) : '-';
        $coursecontext = \context_course::instance($course->id);

        $headerdata = [
            'student' => fullname($user),
            'school' => format_string($course->fullname, true, ['context' => $coursecontext]),
            'intake' => format_string($course->shortname, true, ['context' => $coursecontext]),
            'activity' => format_string($assignment->name, true, ['context' => $modulecontext]),
            'revision' => '1',
            'attemptnumber' => isset($submission->attemptnumber) ? (string)($submission->attemptnumber + 1) : '1',
            'status' => pdf_layout::submission_status((string)$submission->status),
            'organisation' => format_string($SITE->fullname),
            'commenced' => $submittedtime,
            'submitted' => $submittedtime,
            'assessed' => $assessedtime,
            'assessedby' => $gradername,
            'informationtitle' => format_string($assignment->name, true, ['context' => $modulecontext]),
        ];

        $html = pdf_layout::activity_record_header_html($headerdata) .
            self::cover_sheet_html(
                $user,
                $course,
                $assignment,
                $submission,
                $grade,
                $gradername,
                $manifest,
                $onlinetext,
                $modulecontext
            );

        pdf_html::write($pdf, $html);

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
     * @param string $gradername
     * @param array $manifest
     * @param string $onlinetext
     * @param \context_module $modulecontext
     * @return string
     */
    private static function cover_sheet_html(
        \stdClass $user,
        \stdClass $course,
        \stdClass $assignment,
        \stdClass $submission,
        ?\stdClass $grade,
        string $gradername,
        array $manifest,
        string $onlinetext,
        \context_module $modulecontext
    ): string {
        $gradestr = '-';

        if ($grade && isset($grade->grade) && (float)$grade->grade >= 0) {
            $gradestr = format_float((float)$grade->grade, 2);
        }

        $submitted = !empty($submission->timemodified) ? userdate($submission->timemodified) : '-';
        $feedback = self::get_feedback_text($assignment, $grade, $modulecontext);
        $manifestrows = self::manifest_rows($manifest);
        $onlinetextsection = '';
        $str = fn(string $key) => s(get_string($key, 'local_student_export'));

        if (trim($onlinetext) !== '') {
            $onlinetextsection = '
                <h2>' . $str('onlinetextsubmission') . '</h2>
                <div border="1" cellpadding="5">
                    ' . $onlinetext . '
                </div>
            ';
        }

        $teamrow = '';
        if (!empty($submission->groupid) || (int)$submission->userid === 0) {
            $teamrow = '<tr><th>' . $str('teamsubmission') . '</th><td>' . $str('yes') . '</td></tr>';
        }

        $coursecontext = \context_course::instance($course->id);

        return '
        <h2>' . $str('pdfassigntitle') . '</h2>
        <h2>' . $str('student') . '</h2>
            <table border="1" cellpadding="5">
                <tr><th width="30%">' . $str('fullname') . '</th><td width="70%">' . s(fullname($user)) . '</td></tr>
                <tr><th>' . $str('email') . '</th><td>' . s($user->email) . '</td></tr>
            </table>

            <h2>' . $str('assessment') . '</h2>
            <table border="1" cellpadding="5">
                <tr><th width="30%">' . $str('course') . '</th><td width="70%">' .
                    s(format_string($course->fullname, true, ['context' => $coursecontext])) . '</td></tr>
                <tr><th>' . $str('assignment') . '</th><td>' .
                    s(format_string($assignment->name, true, ['context' => $modulecontext])) . '</td></tr>
                <tr><th>' . $str('submissionstatus') . '</th><td>' .
                    s(pdf_layout::submission_status((string)$submission->status)) . '</td></tr>
                ' . $teamrow . '
                <tr><th>' . $str('submitted') . '</th><td>' . s($submitted) . '</td></tr>
                <tr><th>' . $str('grade') . '</th><td>' . s($gradestr) . '</td></tr>
                <tr><th>' . $str('grader') . '</th><td>' . s($gradername) . '</td></tr>
            </table>

            <h2>' . $str('graderfeedback') . '</h2>
            <div border="1" cellpadding="5">' . $feedback . '</div>
            ' . $onlinetextsection . '
            <h2>' . $str('filemanifest') . '</h2>
            <table border="1" cellpadding="5">
                <tr>
                    <th width="25%">' . $str('filename') . '</th>
                    <th width="35%">' . $str('zippath') . '</th>
                    <th width="15%">' . $str('size') . '</th>
                    <th width="25%">' . $str('modified') . '</th>
                </tr>
                ' . $manifestrows . '
            </table>

            <p><em>' . $str('pdfgeneratedby') . '</em></p>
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
            return '<tr><td colspan="4">' . s(get_string('nouploadedfiles', 'local_student_export')) . '</td></tr>';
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
     * Get assignment feedback comments, with their images read through the File API.
     *
     * @param \stdClass $assignment
     * @param \stdClass|null $grade
     * @param \context_module $modulecontext
     * @return string
     */
    private static function get_feedback_text(\stdClass $assignment, ?\stdClass $grade, \context_module $modulecontext): string {
        global $DB;

        if (!$grade) {
            return s(get_string('nograderecord', 'local_student_export'));
        }

        if (!$DB->get_manager()->table_exists('assignfeedback_comments')) {
            return s(get_string('nofeedback', 'local_student_export'));
        }

        $feedback = $DB->get_record('assignfeedback_comments', [
            'assignment' => $assignment->id,
            'grade' => $grade->id,
        ]);

        if (!$feedback || trim((string)$feedback->commenttext) === '') {
            return s(get_string('nofeedback', 'local_student_export'));
        }

        return pdf_html::format_area_text(
            (string)$feedback->commenttext,
            (int)$feedback->commentformat,
            $modulecontext,
            'assignfeedback_comments',
            'feedback',
            (int)$grade->id
        );
    }

    /**
     * Find a final marking sheet stored for this student in the activity, if any.
     *
     * @param \stdClass $user
     * @param \context_module $modulecontext
     * @return string|null
     */
    private static function find_final_marking_sheet(
        \stdClass $user,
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
            $tempdir = make_request_directory();
            $path = $tempdir . '/final-marking-sheet-' . clean_param($file->get_filename(), PARAM_FILE);
            $file->copy_content_to($path);

            return $path;
        }

        return null;
    }

    /**
     * Get the uploaded files of a submission.
     *
     * @param \context_module $modulecontext
     * @param \stdClass $submission
     * @return \stored_file[]
     */
    private static function get_submission_files(\context_module $modulecontext, \stdClass $submission): array {
        return get_file_storage()->get_area_files(
            $modulecontext->id,
            'assignsubmission_file',
            'submission_files',
            $submission->id,
            'filename',
            false
        );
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
        return count(self::get_submission_files($modulecontext, $submission));
    }

    /**
     * Get online text submission HTML, with its images read through the File API.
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
        global $DB;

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

        return pdf_html::format_area_text(
            (string)$record->onlinetext,
            (int)$record->onlineformat,
            $modulecontext,
            'assignsubmission_onlinetext',
            'submissions_onlinetext',
            (int)$submission->id
        );
    }
}
