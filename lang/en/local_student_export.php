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
// along with Moodle.  If not, see <https://www.gnu.org/licenses/>.

/**
 * Language strings for local_student_export.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

defined('MOODLE_INTERNAL') || die();

$string['action'] = 'Action';
$string['activity'] = 'Activity';
$string['activityname'] = 'Activity name';
$string['activityrecord'] = 'Activity Record';
$string['assessed'] = 'Assessed';
$string['assessedby'] = 'Assessed by';
$string['assessment'] = 'Assessment';
$string['assignment'] = 'Assignment';
$string['assignments'] = 'Assignments';
$string['assignments_desc'] = 'Export uploaded files and a compliance cover sheet as a ZIP.';
$string['attemptheading'] = 'Attempt {$a}';
$string['attemptmetadata'] = 'Attempt metadata';
$string['attemptno'] = 'Attempt #';
$string['attemptnumber'] = 'Attempt number';
$string['attemptquestionsheading'] = 'Attempt {$a} - question and answer evidence';
$string['attemptrecordid'] = 'Attempt record ID';
$string['attempts'] = 'Attempts';
$string['attemptsummary'] = 'Attempt summary';
$string['attempttype'] = 'Attempt type';
$string['automarked'] = 'Auto-marked';
$string['back'] = 'Back';
$string['baseattemptlimit'] = 'Base attempt limit';
$string['commenced'] = 'Commenced';
$string['completed'] = 'Completed';
$string['completedattempts'] = 'Completed attempts';
$string['completedon'] = 'Completed';
$string['correctanswer'] = 'Correct answer';
$string['course'] = 'Course';
$string['coursename'] = 'Course name';
$string['download'] = 'Download';
$string['download_evidence'] = 'Download evidence';
$string['downloadall'] = 'Download all evidence';
$string['educatorfeedback'] = 'Educator feedback';
$string['email'] = 'Email';
$string['endtime'] = 'End time';
$string['errorexportfailed'] = 'The evidence export could not be generated.';
$string['errorinvalidactivity'] = 'Invalid activity selected.';
$string['errorinvalidcourse'] = 'Invalid course selected.';
$string['errorinvaliduser'] = 'Invalid student selected.';
$string['errornoattempt'] = 'No completed attempt was found for this student.';
$string['errornosubmission'] = 'No submission was found for this student.';
$string['event'] = 'Event';
$string['evidence'] = 'Evidence';
$string['exportnotice'] = 'Student export notice
=====================

No completed evidence files were found for this student in this course.
No approved final marking sheet was found, so the final marking sheet PDF was not included.

Student: {$a->student}
Course: {$a->course}
Generated: {$a->generated}
';
$string['extraattempts'] = 'Extra attempts granted';
$string['filemanifest'] = 'File manifest';
$string['filename'] = 'Filename';
$string['filterstudents'] = 'Filter students';
$string['finalgrade'] = 'Final grade';
$string['fullname'] = 'Full name';
$string['grade'] = 'Grade';
$string['grader'] = 'Grader';
$string['graderfeedback'] = 'Grader feedback';
$string['herobadge'] = 'Evidence export';
$string['herobadgetop'] = 'VET/RTO';
$string['heroeyebrow'] = 'Compliance evidence collector';
$string['information'] = 'Information';
$string['inprogressattempts'] = 'In progress attempts';
$string['intake'] = 'Intake';
$string['kcsummary'] = 'Knowledge check evidence summary';
$string['knowledgechecks'] = 'Knowledge Checks';
$string['knowledgechecks_desc'] = 'Export completed knowledge check attempts as branded PDFs.';
$string['latestscore'] = 'Latest completed score';
$string['loading'] = 'Loading...';
$string['loadingactivities'] = 'Loading completed activities...';
$string['loadingcourses'] = 'Loading enrolled courses for {$a}...';
$string['loadingstudents'] = 'Loading students...';
$string['marksawarded'] = 'Marks awarded';
$string['modified'] = 'Modified';
$string['next'] = 'Next';
$string['noactivities'] = 'No completed activities were found for this category.';
$string['nocourses'] = 'No enrolled courses found for this student.';
$string['nofeedback'] = 'No feedback text found.';
$string['nograderecord'] = 'No grade record found.';
$string['nomatchingusers'] = 'No matching users found.';
$string['noquestionevidence'] = 'No question evidence found for this attempt.';
$string['notgraded'] = 'Not graded';
$string['notimeline'] = 'No timeline log records found.';
$string['nouploadedfiles'] = 'No uploaded files found for this submission.';
$string['onlinetextsubmission'] = 'Online text submission';
$string['organisation'] = 'Organisation';
$string['overviewassessment'] = 'Assessment';
$string['overviewassessment_desc'] = 'Quizzes, assignments, knowledge checks';
$string['overviewcourse'] = 'Course';
$string['overviewcourse_desc'] = 'Review enrolled course evidence';
$string['overviewexport'] = 'Export';
$string['overviewexport_desc'] = 'PDF reports and ZIP evidence packs';
$string['overviewlabel'] = 'Export workflow overview';
$string['overviewstudent'] = 'Student';
$string['overviewstudent_desc'] = 'Search and select learner records';
$string['pagedescription'] = 'Select a student, choose an enrolled course, and download assessment evidence for completed activities.';
$string['pageheading'] = 'Student evidence export';
$string['pagenumber'] = 'Page {$a}';
$string['passinggrade'] = 'Passing grade';
$string['pdfassigntitle'] = 'Assessment evidence cover sheet';
$string['pdfgeneratedby'] = 'Generated by Moodle local_student_export.';
$string['pdfimageremoved'] = 'Image not included';
$string['pdfkctitle'] = 'Knowledge check assessment evidence';
$string['pdfquiztitle'] = 'Quiz assessment evidence';
$string['pdfsubject'] = 'Assessment evidence';
$string['pluginname'] = 'Student evidence export';
$string['previewattempt'] = 'Preview attempt';
$string['previous'] = 'Previous';
$string['privacy:metadata'] = 'The Student evidence export plugin does not store personal data. It reads existing Moodle records to generate administrator-requested evidence exports.';
$string['questionevidence'] = 'Question and answer evidence';
$string['questionnumber'] = 'Question {$a}';
$string['questionprompt'] = 'Question prompt';
$string['quizsummary'] = 'Quiz evidence summary';
$string['quizzes'] = 'Quizzes';
$string['quizzes_desc'] = 'Export completed quiz attempts as branded PDFs.';
$string['rawmarks'] = '{$a} raw marks';
$string['revision'] = 'Revision';
$string['school'] = 'School';
$string['score'] = 'Score';
$string['searchplaceholder'] = 'Search by name, email, or username';
$string['selectedcategory'] = 'Selected category:';
$string['selectedcourse'] = 'Selected course:';
$string['selectedstudent'] = 'Selected student:';
$string['showingstudents'] = 'Showing {$a->from}-{$a->to} of {$a->total} students';
$string['size'] = 'Size';
$string['startover'] = 'Start over';
$string['starttime'] = 'Start time';
$string['status'] = 'Status';
$string['step1description'] = 'Search for a student to begin collecting assessment evidence.';
$string['step1title'] = 'Step 1: Select a student';
$string['step2description'] = 'Choose one of the student’s enrolled courses.';
$string['step2title'] = 'Step 2: Select a course';
$string['step3description'] = 'Choose the type of assessment evidence to view.';
$string['step3title'] = 'Step 3: Select evidence category';
$string['step4description'] = 'Download the available evidence for each completed activity.';
$string['step4title'] = 'Step 4: Completed activities';
$string['stepactivities'] = 'Activities';
$string['stepcategories'] = 'Categories';
$string['stepcourses'] = 'Courses';
$string['stepstudents'] = 'Students';
$string['student'] = 'Student';
$string['student_export:view'] = 'View and export student assessment evidence';
$string['studentattempt'] = 'Student attempt';
$string['studentfullname'] = 'Student full name';
$string['studentresponse'] = 'Student response';
$string['submissionstatus'] = 'Submission status';
$string['submitted'] = 'Submitted';
$string['target'] = 'Target';
$string['teamsubmission'] = 'Team submission';
$string['timeline'] = 'Timeline';
$string['timestamp'] = 'Timestamp';
$string['timetaken'] = 'Time taken';
$string['totalallowedattempts'] = 'Total allowed attempts';
$string['totalattemptsused'] = 'Total attempts used';
$string['typeassign'] = 'Assignment';
$string['typeknowledgecheck'] = 'Knowledge check';
$string['typequiz'] = 'Quiz';
$string['unlimited'] = 'Unlimited';
$string['viewpdf'] = 'View PDF';
$string['workspaceeyebrow'] = 'Control panel';
$string['workspaceheading'] = 'Evidence export workspace';
$string['yes'] = 'Yes';
$string['zippath'] = 'ZIP path';
