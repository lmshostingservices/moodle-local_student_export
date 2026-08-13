<?php
// This file is part of Moodle - http://moodle.org/.
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// at your option any later version.

/**
 * Language strings for local_student_export.
 *
 * @package    local_student_export
 * @copyright  2026 Your Organisation
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Student evidence export';
$string['student_export:view'] = 'View and export student assessment evidence';

$string['privacy:metadata'] = 'The Student evidence export plugin does not store personal data. It reads existing Moodle records to generate administrator-requested evidence exports.';

$string['pageheading'] = 'Student evidence export';
$string['pagedescription'] = 'Select a student, choose an enrolled course, and download assessment evidence for completed activities.';

$string['selectstudent'] = 'Select student';
$string['searchstudents'] = 'Search students';
$string['selectcourse'] = 'Select course';
$string['selectcategory'] = 'Select evidence category';
$string['activities'] = 'Activities';

$string['quizzes'] = 'Quizzes';
$string['assignments'] = 'Assignments';
$string['knowledgechecks'] = 'Knowledge Checks';

$string['download evidence'] = 'Download Evidence';
$string['download_evidence'] = 'Download evidence';
$string['loading'] = 'Loading...';
$string['noresults'] = 'No results found.';
$string['nocourses'] = 'This student is not enrolled in any matching courses.';
$string['noactivities'] = 'No completed activities were found for this category.';

$string['studentfullname'] = 'Student full name';
$string['studentemail'] = 'Student email';
$string['coursename'] = 'Course name';
$string['activityname'] = 'Activity name';
$string['finalgrade'] = 'Final grade';

$string['attemptmetadata'] = 'Attempt metadata';
$string['starttime'] = 'Start time';
$string['endtime'] = 'End time';
$string['timetaken'] = 'Time taken';

$string['question'] = 'Question';
$string['studentresponse'] = 'Student response';
$string['correctanswer'] = 'Correct answer';
$string['marksawarded'] = 'Marks awarded';
$string['educatorfeedback'] = 'Educator feedback';

$string['timeline'] = 'Timeline';
$string['time'] = 'Time';
$string['event'] = 'Event';

$string['submissionreceipt'] = 'Submission receipt';
$string['submissiontime'] = 'Submission time';
$string['latestatus'] = 'Late status';
$string['grader'] = 'Grader';
$string['graderfeedback'] = 'Grader feedback';
$string['rubricbreakdown'] = 'Rubric breakdown';
$string['filemanifest'] = 'File manifest';
$string['finalmarkingsheet'] = 'Final Marking Sheet';

$string['configbrandheading'] = 'Branding';
$string['configbrandheading_desc'] = 'Configure the branding used on generated evidence PDFs.';
$string['configbrandprimarycolour'] = 'Primary brand colour';
$string['configbrandprimarycolour_desc'] = 'Hex colour used for PDF headings and accents.';
$string['configbrandsecondarycolour'] = 'Secondary brand colour';
$string['configbrandsecondarycolour_desc'] = 'Hex colour used for supporting PDF elements.';
$string['configbrandlogourl'] = 'Logo URL';
$string['configbrandlogourl_desc'] = 'Absolute URL of the logo to display in generated PDFs.';

$string['errornopermission'] = 'You do not have permission to access student evidence exports.';
$string['errorinvaliduser'] = 'Invalid student selected.';
$string['errorinvalidcourse'] = 'Invalid course selected.';
$string['errorinvalidactivity'] = 'Invalid activity selected.';
$string['errorexportfailed'] = 'The evidence export could not be generated.';