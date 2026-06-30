<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Upgrade steps.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
function xmldb_local_moodle_proctor_upgrade($oldversion) {
    global $DB;
    $dbman = $DB->get_manager();

    if ($oldversion < 2026061500) {
        upgrade_plugin_savepoint(true, 2026061500, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026061600) {
        upgrade_plugin_savepoint(true, 2026061600, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062400) {
        $table = new xmldb_table('local_moodle_proctor_enroll');
        $fields = [
            new xmldb_field('idphotopath', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'photopath'),
            new xmldb_field('faceverified', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0', 'idphotopath'),
            new xmldb_field('facematchscore', XMLDB_TYPE_NUMBER, '5, 2', null, null, null, null, 'faceverified'),
            new xmldb_field('verifydetail', XMLDB_TYPE_TEXT, null, null, null, null, null, 'facematchscore'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026062400, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062500) {
        $table = new xmldb_table('local_moodle_proctor_enroll');
        $fields = [
            new xmldb_field('idrut', XMLDB_TYPE_CHAR, '12', null, null, null, null, 'idphotopath'),
            new xmldb_field('idfullname', XMLDB_TYPE_CHAR, '255', null, null, null, null, 'idrut'),
        ];
        foreach ($fields as $field) {
            if (!$dbman->field_exists($table, $field)) {
                $dbman->add_field($table, $field);
            }
        }
        upgrade_plugin_savepoint(true, 2026062500, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062510) {
        if (get_config('local_moodle_proctor', 'createrutfield') !== '0') {
            \local_moodle_proctor\profile_rut_manager::ensure_field();
        }
        upgrade_plugin_savepoint(true, 2026062510, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062520) {
        \local_moodle_proctor\worker_config_sync::sync();
        upgrade_plugin_savepoint(true, 2026062520, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062530) {
        if (get_config('local_moodle_proctor', 'embeddedpython') === false) {
            set_config('embeddedpython', 1, 'local_moodle_proctor');
        }
        if (get_config('local_moodle_proctor', 'pythontimeout') === false) {
            set_config('pythontimeout', 120, 'local_moodle_proctor');
        }
        upgrade_plugin_savepoint(true, 2026062530, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062540) {
        if (get_config('local_moodle_proctor', 'immediateanalysis') === false) {
            set_config('immediateanalysis', 1, 'local_moodle_proctor');
        }
        if (get_config('local_moodle_proctor', 'enablelivealerts') === false) {
            set_config('enablelivealerts', 1, 'local_moodle_proctor');
        }
        if (get_config('local_moodle_proctor', 'alertadminqueue') === false) {
            set_config('alertadminqueue', 1, 'local_moodle_proctor');
        }
        if (get_config('local_moodle_proctor', 'queuestaleminutes') === false) {
            set_config('queuestaleminutes', 15, 'local_moodle_proctor');
        }
        if (get_config('local_moodle_proctor', 'queuealertcooldown') === false) {
            set_config('queuealertcooldown', 3600, 'local_moodle_proctor');
        }
        if (get_config('local_moodle_proctor', 'pythonenabled') === false) {
            set_config('pythonenabled', 1, 'local_moodle_proctor');
        }
        upgrade_plugin_savepoint(true, 2026062540, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062550) {
        $rutreport = \local_moodle_proctor\profile_rut_manager::ensure_field_with_status();
        if ($rutreport['status'] === 'created') {
            set_config('rutfield_bootstrap', 'created', 'local_moodle_proctor');
        } else if ($rutreport['status'] === 'existing') {
            set_config('rutfield_bootstrap', 'existing', 'local_moodle_proctor');
        }
        upgrade_plugin_savepoint(true, 2026062550, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062560) {
        upgrade_plugin_savepoint(true, 2026062560, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062561) {
        upgrade_plugin_savepoint(true, 2026062561, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062562) {
        $path = get_config('local_moodle_proctor', 'storagepath');
        if ($path === false || $path === '' || $path === '/mnt/storage/{moodlehost}') {
            set_config('storagepath', '{dataroot}/proctor', 'local_moodle_proctor');
        }
        upgrade_plugin_savepoint(true, 2026062562, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062563) {
        upgrade_plugin_savepoint(true, 2026062563, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062564) {
        upgrade_plugin_savepoint(true, 2026062564, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062565) {
        upgrade_plugin_savepoint(true, 2026062565, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062566) {
        upgrade_plugin_savepoint(true, 2026062566, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062567) {
        upgrade_plugin_savepoint(true, 2026062567, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062568) {
        upgrade_plugin_savepoint(true, 2026062568, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062569) {
        upgrade_plugin_savepoint(true, 2026062569, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062570) {
        upgrade_plugin_savepoint(true, 2026062570, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062571) {
        upgrade_plugin_savepoint(true, 2026062571, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062572) {
        upgrade_plugin_savepoint(true, 2026062572, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062573) {
        upgrade_plugin_savepoint(true, 2026062573, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062574) {
        upgrade_plugin_savepoint(true, 2026062574, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062575) {
        upgrade_plugin_savepoint(true, 2026062575, 'local', 'moodle_proctor');
    }

    return true;
}
