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

/**
 * Main interface for local_student_export.
 *
 * @package    local_student_export
 * @copyright  2026 Your Organisation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

$context = context_system::instance();

require_login();
require_capability('local/student_export:view', $context);

$PAGE->set_context($context);
$PAGE->set_url(new moodle_url('/local/student_export/index.php'));
$PAGE->set_pagelayout('admin');
$PAGE->set_title(get_string('pluginname', 'local_student_export'));
$PAGE->set_heading(get_string('pageheading', 'local_student_export'));

$PAGE->requires->js_call_amd('local_student_export/app', 'init');
$PAGE->requires->css('/local/student_export/styles/dashboard.css');

echo $OUTPUT->header();

$templatecontext = [
    'heading' => get_string('pageheading', 'local_student_export'),
    'description' => get_string('pagedescription', 'local_student_export'),
];

echo $OUTPUT->render_from_template('local_student_export/app', $templatecontext);

echo $OUTPUT->footer();
