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

namespace local_student_export\external;

use context_system;
use core_external\external_api;
use core_external\external_function_parameters;
use core_external\external_multiple_structure;
use core_external\external_single_structure;
use core_external\external_value;

/**
 * Search and paginate users for the Student Evidence Export interface.
 *
 * @package    local_student_export
 * @copyright  2026 LMS Labs (LMS Hosting Services)
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class search_users extends external_api {
    /**
     * Execute parameters.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'query' => new external_value(PARAM_TEXT, 'Search query', VALUE_DEFAULT, ''),
            'page' => new external_value(PARAM_INT, 'Zero-based page number', VALUE_DEFAULT, 0),
            'perpage' => new external_value(PARAM_INT, 'Users per page', VALUE_DEFAULT, 20),
        ]);
    }

    /**
     * Execute.
     *
     * @param string $query
     * @param int $page
     * @param int $perpage
     * @return array
     */
    public static function execute(string $query = '', int $page = 0, int $perpage = 20): array {
        global $DB;

        $params = self::validate_parameters(self::execute_parameters(), [
            'query' => $query,
            'page' => $page,
            'perpage' => $perpage,
        ]);

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('local/student_export:view', $context);

        $query = trim($params['query']);
        $page = max(0, (int)$params['page']);
        $perpage = max(1, min((int)$params['perpage'], 50));
        $offset = $page * $perpage;

        $fullname = $DB->sql_fullname('u.firstname', 'u.lastname');

        $where = "u.deleted = 0
              AND u.confirmed = 1
              AND u.suspended = 0
              AND u.id <> :guestid";

        $sqlparams = [
            'guestid' => 1,
        ];

        if ($query !== '') {
            $fullnamelike = $DB->sql_like($fullname, ':fullname', false, false);
            $emaillike = $DB->sql_like('u.email', ':email', false, false);
            $usernamelike = $DB->sql_like('u.username', ':username', false, false);

            $where .= " AND (
                {$fullnamelike}
                OR {$emaillike}
                OR {$usernamelike}
            )";

            $search = '%' . $DB->sql_like_escape($query) . '%';

            $sqlparams['fullname'] = $search;
            $sqlparams['email'] = $search;
            $sqlparams['username'] = $search;
        }

        $total = $DB->count_records_sql(
            "SELECT COUNT(1)
               FROM {user} u
              WHERE {$where}",
            $sqlparams
        );

        // All name fields, so fullname() works with any configured name format.
        $namefields = \core_user\fields::for_name()->get_sql('u', false, '', '', false)->selects;

        $records = $DB->get_records_sql(
            "SELECT u.id,
                    u.email,
                    u.username,
                    {$namefields}
               FROM {user} u
              WHERE {$where}
           ORDER BY u.lastname ASC,
                    u.firstname ASC,
                    u.email ASC",
            $sqlparams,
            $offset,
            $perpage
        );

        $users = [];

        foreach ($records as $record) {
            $users[] = [
                'id' => (int)$record->id,
                'fullname' => fullname($record),
                'email' => $record->email,
                'username' => $record->username,
            ];
        }

        return [
            'users' => $users,
            'query' => $query,
            'page' => $page,
            'perpage' => $perpage,
            'total' => (int)$total,
            'hasprevious' => $page > 0,
            'hasnext' => ($offset + $perpage) < $total,
            'previouspage' => max(0, $page - 1),
            'nextpage' => $page + 1,
        ];
    }

    /**
     * Execute returns.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'users' => new external_multiple_structure(
                new external_single_structure([
                    'id' => new external_value(PARAM_INT, 'User ID'),
                    'fullname' => new external_value(PARAM_TEXT, 'Full name'),
                    'email' => new external_value(PARAM_TEXT, 'Email address'),
                    'username' => new external_value(PARAM_TEXT, 'Username'),
                ])
            ),
            'query' => new external_value(PARAM_TEXT, 'Search query'),
            'page' => new external_value(PARAM_INT, 'Current zero-based page'),
            'perpage' => new external_value(PARAM_INT, 'Users per page'),
            'total' => new external_value(PARAM_INT, 'Total matching users'),
            'hasprevious' => new external_value(PARAM_BOOL, 'Has previous page'),
            'hasnext' => new external_value(PARAM_BOOL, 'Has next page'),
            'previouspage' => new external_value(PARAM_INT, 'Previous page'),
            'nextpage' => new external_value(PARAM_INT, 'Next page'),
        ]);
    }
}
