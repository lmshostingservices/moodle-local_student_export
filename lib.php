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
 * Library callbacks for local_student_export.
 *
 * @package    local_student_export
 * @copyright  2026 Your Organisation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

/**
 * Add plugin page to the site administration tree.
 *
 * @param navigation_node $adminroot
 * @param stdClass $settings
 */
function local_student_export_extend_navigation(global_navigation $navigation): void {
    global $PAGE;

    $context = context_system::instance();

    if (!isloggedin() || isguestuser() || !has_capability('local/student_export:view', $context)) {
        return;
    }

    $node = navigation_node::create(
        get_string('pluginname', 'local_student_export'),
        new moodle_url('/local/student_export/index.php'),
        navigation_node::TYPE_CUSTOM,
        null,
        'local_student_export',
        new pix_icon('i/report', '')
    );

    $navigation->add_node($node);
}