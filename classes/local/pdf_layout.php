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

/**
 * Shared PDF layout helper.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class pdf_layout {
    /**
     * Build the top "Activity Record" section used by all exports.
     *
     * @param array $data
     * @return string
     */
    public static function activity_record_header_html(array $data): string {
        global $CFG, $SITE;

        $logo = $CFG->dirroot . '/local/student_export/pix/logo.png';
        $logohtml = '';
        $centerlogohtml = '';

        if (file_exists($logo)) {
            $logodata = base64_encode(file_get_contents($logo));
            $logosrc = 'data:image/png;base64,' . $logodata;

            $logohtml = '<img src="' . $logosrc . '" style="width:120px; height:auto;" />';
            $centerlogohtml = '<img src="' . $logosrc . '" style="width:180px; height:auto;" />';
        }

        $student = self::val($data, 'student');
        $school = self::val($data, 'school');
        $intake = self::val($data, 'intake');
        $activity = self::val($data, 'activity');
        $revision = self::val($data, 'revision');
        $attemptnumber = self::val($data, 'attemptnumber');

        $status = self::val($data, 'status');
        $organisation = self::val($data, 'organisation', format_string($SITE->fullname));
        $commenced = self::val($data, 'commenced');
        $submitted = self::val($data, 'submitted');
        $assessed = self::val($data, 'assessed');
        $assessedby = self::val($data, 'assessedby');

        $informationtitle = self::val($data, 'informationtitle', $activity);
        $str = fn(string $key) => s(get_string($key, 'local_student_export'));

        return '
<style>
    .lse-title {
        font-size: 24px;
        font-weight: bold;
        color: #0f172a;
    }
    .lse-label {
        font-size: 11px;
        font-weight: bold;
        color: #0f172a;
    }
    .lse-value {
        font-size: 11px;
        color: #111827;
    }
    .lse-info {
        font-size: 12px;
        color: #111827;
    }
    .lse-activity-title {
        font-size: 14px;
        font-weight: bold;
        color: #0f172a;
    }
</style>

<table cellpadding="0" cellspacing="0" width="100%">
    <tr>
        <td width="70%">
            <span class="lse-title">' . $str('activityrecord') . '</span>
        </td>
        <td width="30%" align="right">
            ' . $logohtml . '
        </td>
    </tr>
</table>

<br><br>

<table cellpadding="2" cellspacing="0" width="100%">
    <tr>
        <td width="13%" class="lse-label">' . $str('student') . '</td>
        <td width="37%" class="lse-value">- ' . s($student) . '</td>

        <td width="16%" class="lse-label">' . $str('status') . '</td>
        <td width="34%" class="lse-value">' . s($status) . '</td>
    </tr>
    <tr>
        <td class="lse-label">' . $str('school') . '</td>
        <td class="lse-value">' . s($school) . '</td>

        <td class="lse-label">' . $str('organisation') . '</td>
        <td class="lse-value">' . s($organisation) . '</td>
    </tr>
    <tr>
        <td class="lse-label">' . $str('intake') . '</td>
        <td class="lse-value">' . s($intake) . '</td>

        <td class="lse-label">' . $str('commenced') . '</td>
        <td class="lse-value">' . s($commenced) . '</td>
    </tr>
    <tr>
        <td class="lse-label">' . $str('activity') . '</td>
        <td class="lse-value">' . s($activity) . '</td>

        <td class="lse-label">' . $str('submitted') . '</td>
        <td class="lse-value">' . s($submitted) . '</td>
    </tr>
    <tr>
        <td class="lse-label">' . $str('revision') . '</td>
        <td class="lse-value">' . s($revision) . '</td>

        <td class="lse-label">' . $str('assessed') . '</td>
        <td class="lse-value">' . s($assessed) . '</td>
    </tr>
    <tr>
        <td class="lse-label">' . $str('attemptno') . '</td>
        <td class="lse-value">' . s($attemptnumber) . '</td>

        <td class="lse-label">' . $str('assessedby') . '</td>
        <td class="lse-value">' . s($assessedby) . '</td>
    </tr>
</table>

<br><br>

<div class="lse-info">' . $str('information') . '</div>

<br>

<div class="lse-activity-title">' . s($informationtitle) . '</div>

<br><br>

<div align="center">
    ' . $centerlogohtml . '
</div>

<br>

<table cellpadding="0" cellspacing="0" width="100%">
    <tr>
        <td style="height:1px; background-color:#4950cb;"></td>
    </tr>
    <tr>
        <td style="height:1px; background-color:#a8ca55;"></td>
    </tr>
</table>

<br><br>
';
    }

    /**
     * Human-readable submission status, using the assignment's own wording.
     *
     * @param string $status Submission status code.
     * @return string
     */
    public static function submission_status(string $status): string {
        if ($status !== '' && get_string_manager()->string_exists('submissionstatus_' . $status, 'assign')) {
            return get_string('submissionstatus_' . $status, 'assign');
        }

        return $status !== '' ? $status : '-';
    }

    /**
     * Safe value getter.
     *
     * @param array $data
     * @param string $key
     * @param string $default
     * @return string
     */
    private static function val(array $data, string $key, string $default = '-'): string {
        if (!array_key_exists($key, $data)) {
            return $default;
        }

        $value = $data[$key];

        if ($value === null || $value === '') {
            return $default;
        }

        return (string)$value;
    }
}
