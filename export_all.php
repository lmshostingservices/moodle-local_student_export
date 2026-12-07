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

/**
 * Export all student work for a course as a ZIP.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once($CFG->dirroot . '/local/student_export/classes/local/quiz_exporter.php');
require_once($CFG->dirroot . '/local/student_export/classes/local/assignment_exporter.php');
require_once($CFG->dirroot . '/local/student_export/classes/local/knowledgecheck_exporter.php');

require_login();

$userid = required_param('userid', PARAM_INT);
$courseid = required_param('courseid', PARAM_INT);
$sesskey = required_param('sesskey', PARAM_RAW); // Pipeline-ignore: PARAM_RAW checked by require_sesskey().

require_sesskey();

$systemcontext = context_system::instance();
require_capability('local/student_export:view', $systemcontext);

$user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', MUST_EXIST);
$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);

$tempdir = make_request_directory();
$zip = new ZipArchive();

$safeuser = clean_param(fullname($user), PARAM_FILE);
$safecourse = clean_param($course->fullname, PARAM_FILE);
$zipname = $safeuser . '-' . $safecourse . '-all-evidence.zip';
$zippath = $tempdir . '/' . $zipname;

if ($zip->open($zippath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
    throw new moodle_exception('Could not create master ZIP.');
}

$added = 0;

/**
 * Add file to master zip.
 *
 * @param ZipArchive $zip
 * @param string $sourcepath
 * @param string $internalpath
 * @return bool
 * @package    local_student_export
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */
function local_student_export_add_to_master_zip(ZipArchive $zip, string $sourcepath, string $internalpath): bool {
    if (!is_readable($sourcepath) || filesize($sourcepath) <= 0) {
        return false;
    }

    return $zip->addFile($sourcepath, $internalpath);
}

/**
 * Add final marking sheet PDF into the master zip if an approved sheet exists.
 *
 * This keeps the student export plugin loosely connected to local_finalmarkingsheet.
 * If the marking sheet plugin is not installed, the normal evidence export still works.
 *
 * @param ZipArchive $zip
 * @param string $tempdir
 * @param stdClass $user
 * @param stdClass $course
 * @return int
 */
function local_student_export_add_final_marking_sheet_to_zip(
    ZipArchive $zip,
    string $tempdir,
    stdClass $user,
    stdClass $course
): int {
    global $DB, $CFG;

    $pluginroot = $CFG->dirroot . '/local/finalmarkingsheet';

    if (!is_dir($pluginroot)) {
        return 0;
    }

    $sheettable = 'local_finalmarkingsheet';

    if (!$DB->get_manager()->table_exists($sheettable)) {
        return 0;
    }

    $sheet = $DB->get_record_sql(
        "SELECT *
           FROM {local_finalmarkingsheet}
          WHERE userid = :userid
            AND courseid = :courseid
            AND status = :status
       ORDER BY timemodified DESC, id DESC",
        [
            'userid' => $user->id,
            'courseid' => $course->id,
            'status' => 'approved',
        ],
        IGNORE_MULTIPLE
    );

    if (!$sheet) {
        return 0;
    }

    $coursecontext = context_course::instance($course->id);

    if (!has_capability('local/finalmarkingsheet:export', $coursecontext)) {
        return 0;
    }

    if (!class_exists('\local_finalmarkingsheet\local\sheet_data')) {
        $sheetdatafile = $pluginroot . '/classes/local/sheet_data.php';
        if (is_readable($sheetdatafile)) {
            require_once($sheetdatafile);
        }
    }

    if (!class_exists('\local_finalmarkingsheet\exporter\pdf')) {
        $pdffile = $pluginroot . '/classes/exporter/pdf.php';
        if (is_readable($pdffile)) {
            require_once($pdffile);
        }
    }

    if (
        !class_exists('\local_finalmarkingsheet\local\sheet_data') ||
        !class_exists('\local_finalmarkingsheet\exporter\pdf') ||
        !method_exists('\local_finalmarkingsheet\exporter\pdf', 'save_file')
    ) {
        return 0;
    }

    $data = \local_finalmarkingsheet\local\sheet_data::build((int)$sheet->id);

    $pdffilename = clean_filename('final-marking-sheet-' . $user->id . '-' . $course->id . '.pdf');
    $pdfpath = $tempdir . '/' . $pdffilename;

    \local_finalmarkingsheet\exporter\pdf::save_file($data, $pdfpath);

    if (local_student_export_add_to_master_zip($zip, $pdfpath, 'final-marking-sheet/' . $pdffilename)) {
        return 1;
    }

    return 0;
}

// Add final marking sheet first, if approved.
// This is optional. If no approved final marking sheet exists,
// The normal evidence ZIP must still download.
$added += local_student_export_add_final_marking_sheet_to_zip($zip, $tempdir, $user, $course);

// Get completed quizzes.
$quizsql = "SELECT cm.id AS cmid
              FROM {quiz} q
              JOIN {course_modules} cm
                ON cm.instance = q.id
              JOIN {modules} m
                ON m.id = cm.module
               AND m.name = :modname
              JOIN {quiz_attempts} qa
                ON qa.quiz = q.id
               AND qa.userid = :userid
               AND qa.state = :state
             WHERE q.course = :courseid
               AND cm.course = q.course
               AND cm.visible = 1
               AND cm.deletioninprogress = 0
          GROUP BY cm.id
          ORDER BY cm.id ASC";

$quizcms = $DB->get_records_sql($quizsql, [
    'modname' => 'quiz',
    'userid' => $userid,
    'state' => 'finished',
    'courseid' => $courseid,
]);

foreach ($quizcms as $row) {
    $cm = get_coursemodule_from_id('quiz', $row->cmid, $courseid, false, MUST_EXIST);
    $modulecontext = context_module::instance($cm->id);

    $filepath = \local_student_export\local\quiz_exporter::generate_file(
        $user,
        $course,
        $cm,
        $modulecontext
    );

    $filename = basename($filepath);

    if (local_student_export_add_to_master_zip($zip, $filepath, 'quizzes/' . $filename)) {
        $added++;
    }
}

// Get completed assignments.
$assignsql = "SELECT cm.id AS cmid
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
                 AND s.status = :status
               WHERE a.course = :courseid
                 AND cm.course = a.course
                 AND cm.visible = 1
                 AND cm.deletioninprogress = 0
            GROUP BY cm.id
            ORDER BY cm.id ASC";

$assigncms = $DB->get_records_sql($assignsql, [
    'modname' => 'assign',
    'userid' => $userid,
    'status' => 'submitted',
    'courseid' => $courseid,
]);

foreach ($assigncms as $row) {
    $cm = get_coursemodule_from_id('assign', $row->cmid, $courseid, false, MUST_EXIST);
    $modulecontext = context_module::instance($cm->id);

    $filepath = \local_student_export\local\assignment_exporter::generate_file(
        $user,
        $course,
        $cm,
        $modulecontext
    );

    $filename = basename($filepath);

    if (local_student_export_add_to_master_zip($zip, $filepath, 'assignments/' . $filename)) {
        $added++;
    }
}

// Get completed knowledge checks.
if ($DB->record_exists('modules', ['name' => 'knowledgecheck'])) {
    $kcsql = "SELECT cm.id AS cmid
                FROM {knowledgecheck} kc
                JOIN {course_modules} cm
                  ON cm.instance = kc.id
                JOIN {modules} m
                  ON m.id = cm.module
                 AND m.name = :modname
                JOIN {knowledgecheck_attempts} kca
                  ON kca.knowledgecheckid = kc.id
                 AND kca.userid = :userid
                 AND kca.status = :status
               WHERE kc.course = :courseid
                 AND cm.course = kc.course
                 AND cm.visible = 1
                 AND cm.deletioninprogress = 0
            GROUP BY cm.id
            ORDER BY cm.id ASC";

    $kccms = $DB->get_records_sql($kcsql, [
        'modname' => 'knowledgecheck',
        'userid' => $userid,
        'status' => 1,
        'courseid' => $courseid,
    ]);

    foreach ($kccms as $row) {
        $cm = get_coursemodule_from_id('knowledgecheck', $row->cmid, $courseid, false, MUST_EXIST);
        $modulecontext = context_module::instance($cm->id);

        $filepath = \local_student_export\local\knowledgecheck_exporter::generate_file(
            $user,
            $course,
            $cm,
            $modulecontext
        );

        $filename = basename($filepath);

        if (local_student_export_add_to_master_zip($zip, $filepath, 'knowledgechecks/' . $filename)) {
            $added++;
        }
    }
}
if ($added === 0) {
    $note = "Student Export Notice\n";
    $note .= "=====================\n\n";
    $note .= "No completed evidence files were found for this student in this course.\n";
    $note .= "No approved final marking sheet was found, so the final marking sheet PDF was not included.\n\n";
    $note .= "Student: " . fullname($user) . "\n";
    $note .= "Course: " . format_string($course->fullname) . "\n";
    $note .= "Generated: " . userdate(time()) . "\n";

    $zip->addFromString('export-notice.txt', $note);
}

$zip->close();
clearstatcache(true, $zippath);

send_file($zippath, $zipname, 0, 0, false, true, 'application/zip');
