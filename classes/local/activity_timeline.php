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
 * Reads a student's activity timeline through the log manager.
 *
 * Uses whichever enabled log store can be queried (the standard log store first), so the
 * export keeps working when the standard store is disabled or replaced.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class activity_timeline {
    /** @var int Most log entries shown in one export. */
    public const MAX_EVENTS = 500;

    /**
     * Get the timeline for one user in one course module.
     *
     * @param int $userid User id.
     * @param int $courseid Course id.
     * @param int $cmid Course module id.
     * @param string|null $component Only events from this component, or null for all.
     * @return array[] Each with timestr, eventname, action and target.
     */
    public static function get(int $userid, int $courseid, int $cmid, ?string $component = null): array {
        $reader = self::get_reader();
        if (!$reader) {
            return [];
        }

        $select = 'userid = :userid AND courseid = :courseid AND contextlevel = :contextlevel AND contextinstanceid = :cmid';
        $params = [
            'userid' => $userid,
            'courseid' => $courseid,
            'contextlevel' => CONTEXT_MODULE,
            'cmid' => $cmid,
        ];

        if ($component !== null) {
            $select .= ' AND component = :component';
            $params['component'] = $component;
        }

        $events = $reader->get_events_select($select, $params, 'timecreated ASC', 0, self::MAX_EVENTS);

        $timeline = [];
        foreach ($events as $event) {
            $timeline[] = [
                'timestr' => userdate((int)$event->timecreated),
                'eventname' => $event->eventname,
                'action' => $event->action,
                'target' => $event->target,
            ];
        }

        return $timeline;
    }

    /**
     * Pick an enabled log reader that supports SQL queries.
     *
     * @return \core\log\sql_reader|null
     */
    private static function get_reader(): ?\core\log\sql_reader {
        $readers = get_log_manager()->get_readers('\core\log\sql_reader');
        if (empty($readers)) {
            return null;
        }

        return $readers['logstore_standard'] ?? reset($readers);
    }
}
