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
 * local_student_export file.
 *
 * @package    local_student_export
 * @copyright  2026 LMS-Labs
 * @license    http://www.gnu.org/licenses/gpl-3.0.html GNU GPL v3 or later
 */

// This file is part of Moodle - http://moodle.org/.

defined('MOODLE_INTERNAL') || die();

$functions = [
    'local_student_export_search_users' => [
        'classname' => 'local_student_export\external\search_users',
        'methodname' => 'execute',
        'description' => 'Search users for the student evidence export interface.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/student_export:view',
    ],

    'local_student_export_get_user_courses' => [
        'classname' => 'local_student_export\external\get_user_courses',
        'methodname' => 'execute',
        'description' => 'Get enrolled courses for a selected user.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/student_export:view',
    ],

    'local_student_export_get_completed_activities' => [
        'classname' => 'local_student_export\external\get_completed_activities',
        'methodname' => 'execute',
        'description' => 'Get completed activities for a selected user, course, and evidence category.',
        'type' => 'read',
        'ajax' => true,
        'capabilities' => 'local/student_export:view',
    ],
];