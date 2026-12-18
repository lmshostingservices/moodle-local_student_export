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
 * Evidence export endpoint for local_student_export.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_student_export\local\assignment_exporter;
use local_student_export\local\quiz_exporter;
use local_student_export\local\knowledgecheck_exporter;

$userid = required_param('userid', PARAM_INT);
$courseid = required_param('courseid', PARAM_INT);
$cmid = required_param('cmid', PARAM_INT);
$type = required_param('type', PARAM_ALPHA);
$mode = optional_param('mode', 'download', PARAM_ALPHA);

if (!in_array($mode, ['view', 'download'], true)) {
    $mode = 'download';
}

require_login();
require_sesskey();

$systemcontext = context_system::instance();
require_capability('local/student_export:view', $systemcontext);

if (!in_array($type, ['assign', 'quiz', 'knowledgecheck'], true)) {
    throw new moodle_exception('errorinvalidactivity', 'local_student_export');
}

$user = $DB->get_record('user', ['id' => $userid, 'deleted' => 0], '*', MUST_EXIST);
$course = $DB->get_record('course', ['id' => $courseid], '*', MUST_EXIST);
$cm = get_coursemodule_from_id($type, $cmid, $courseid, false, MUST_EXIST);
$modulecontext = context_module::instance($cm->id);

$PAGE->set_context($modulecontext);
$PAGE->set_url(new moodle_url('/local/student_export/export.php', [
    'userid' => $userid,
    'courseid' => $courseid,
    'cmid' => $cmid,
    'type' => $type,
    'mode' => $mode,
]));

switch ($type) {
    case 'assign':
        assignment_exporter::download($user, $course, $cm, $modulecontext, $mode);
        break;

    case 'quiz':
        quiz_exporter::download($user, $course, $cm, $modulecontext, $mode);
        break;

    case 'knowledgecheck':
        knowledgecheck_exporter::download($user, $course, $cm, $modulecontext, $mode);
        break;

    default:
        throw new moodle_exception('errorinvalidactivity', 'local_student_export');
}
