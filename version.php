<?php
// This file is part of Moodle - http://moodle.org/.
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// at your option any later version.

/**
 * Version metadata for local_student_export.
 *
 * @package    local_student_export
 * @copyright  2026 Your Organisation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$plugin->component = 'local_student_export';
$plugin->version   = 2026120700;
$plugin->requires  = 2023042400; // Moodle 4.2.0.
$plugin->supported = [402, 503];
$plugin->maturity  = MATURITY_STABLE;
$plugin->release   = '0.2.2';