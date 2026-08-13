<?php
defined('MOODLE_INTERNAL') || die();

function xmldb_local_student_export_upgrade($oldversion) {
    if ($oldversion < 2026071500) {
        upgrade_plugin_savepoint(true, 2026071500, 'local', 'student_export');
    }
    return true;
}
