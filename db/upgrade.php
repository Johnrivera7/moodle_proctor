<?php
// This file is part of Moodle - https://moodle.org/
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

    if ($oldversion < 2026062593) {
        $table = new xmldb_table('local_moodle_proctor_ocr_log');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('istest', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('source', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'enrollment');
            $table->add_field('engine', XMLDB_TYPE_CHAR, '30', null, XMLDB_NOTNULL, null, 'google-vision');
            $table->add_field('success', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('httpcode', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('billable', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('rut', XMLDB_TYPE_CHAR, '12', null, null, null, null);
            $table->add_field('fullname', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('errormsg', XMLDB_TYPE_CHAR, '500', null, null, null, null);
            $table->add_field('resultjson', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('imagerelpath', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $table->add_index('timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
            $table->add_index('istest-time', XMLDB_INDEX_NOTUNIQUE, ['istest', 'timecreated']);
            $dbman->create_table($table);
        }
        if (get_config('local_moodle_proctor', 'googlevisionmonthlylimit') === false) {
            set_config('googlevisionmonthlylimit', 1000, 'local_moodle_proctor');
        }
        if (get_config('local_moodle_proctor', 'googlevisionalertpercent') === false) {
            set_config('googlevisionalertpercent', 90, 'local_moodle_proctor');
        }
        if (get_config('local_moodle_proctor', 'googlevisionalertenabled') === false) {
            set_config('googlevisionalertenabled', 1, 'local_moodle_proctor');
        }
        if (get_config('local_moodle_proctor', 'googlevisionkeeplogimages') === false) {
            set_config('googlevisionkeeplogimages', 1, 'local_moodle_proctor');
        }
        upgrade_plugin_savepoint(true, 2026062593, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026062607) {
        $table = new xmldb_table('local_moodle_proctor_facematch');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('sessionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('source', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'enrollment');
            $table->add_field('provider', XMLDB_TYPE_CHAR, '20', null, XMLDB_NOTNULL, null, 'rekognition');
            $table->add_field('istest', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('similarity', XMLDB_TYPE_NUMBER, '5, 2', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('threshold', XMLDB_TYPE_NUMBER, '5, 2', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('matched', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('success', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('httpcode', XMLDB_TYPE_INTEGER, '4', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('billable', XMLDB_TYPE_INTEGER, '1', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('errormsg', XMLDB_TYPE_CHAR, '500', null, null, null, null);
            $table->add_field('sourceimg', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('targetimg', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $table->add_index('timecreated', XMLDB_INDEX_NOTUNIQUE, ['timecreated']);
            $table->add_index('coursesource', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'source']);
            $table->add_index('userkey', XMLDB_INDEX_NOTUNIQUE, ['userid', 'courseid']);
            $dbman->create_table($table);
        }
        $facedefaults = [
            'rekognitionmonthlylimit' => 1000,
            'rekognitionalertpercent' => 90,
            'rekognitionalertenabled' => 1,
            'rekognitionkeeplogimages' => 1,
            'rekognitionexcludetests' => 0,
            'requirequizidentity' => 1,
        ];
        foreach ($facedefaults as $key => $value) {
            if (get_config('local_moodle_proctor', $key) === false) {
                set_config($key, $value, 'local_moodle_proctor');
            }
        }
        upgrade_plugin_savepoint(true, 2026062607, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026101701) {
        $table = new xmldb_table('local_moodle_proctor_violation');
        if (!$dbman->table_exists($table)) {
            $table->add_field('id', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, XMLDB_SEQUENCE, null);
            $table->add_field('sessionid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('userid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, null);
            $table->add_field('courseid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('quizid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('attemptid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('reason', XMLDB_TYPE_CHAR, '50', null, XMLDB_NOTNULL, null, null);
            $table->add_field('detail', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('snapshotid', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('evidencepath', XMLDB_TYPE_CHAR, '255', null, null, null, null);
            $table->add_field('status', XMLDB_TYPE_INTEGER, '2', null, XMLDB_NOTNULL, null, '1');
            $table->add_field('releasedby', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('releasenote', XMLDB_TYPE_TEXT, null, null, null, null, null);
            $table->add_field('timereleased', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_field('timecreated', XMLDB_TYPE_INTEGER, '10', null, XMLDB_NOTNULL, null, '0');
            $table->add_key('primary', XMLDB_KEY_PRIMARY, ['id']);
            $table->add_key('userid', XMLDB_KEY_FOREIGN, ['userid'], 'user', ['id']);
            $table->add_index('attemptstatus', XMLDB_INDEX_NOTUNIQUE, ['attemptid', 'status']);
            $table->add_index('coursetime', XMLDB_INDEX_NOTUNIQUE, ['courseid', 'timecreated']);
            $dbman->create_table($table);
        }

        $config = get_config('local_moodle_proctor');
        // One interval now drives capture + identity check; 5 min keeps Rekognition usage low.
        if (!isset($config->camshotinterval) || (int) $config->camshotinterval === 30) {
            set_config('camshotinterval', 300, 'local_moodle_proctor');
        }
        // The local engine is now SFace (cosine x100, 36 = OpenCV reference); 55 was the old histogram default.
        if (!isset($config->facematchthreshold) || (int) $config->facematchthreshold === 55) {
            set_config('facematchthreshold', 36, 'local_moodle_proctor');
        }
        $defaults = [
            'facecheckinterval' => 30,
            'quizreference' => 'face',
            'violationaction' => 'block',
            'nofacetolerance' => 2,
            'enrollmentvalidity' => 0,
            'notifyviolations' => 1,
        ];
        foreach ($defaults as $key => $value) {
            if (get_config('local_moodle_proctor', $key) === false) {
                set_config($key, $value, 'local_moodle_proctor');
            }
        }
        upgrade_plugin_savepoint(true, 2026101701, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026101702) {
        // Non-editing teachers can also give another chance on blocked attempts.
        $syscontext = context_system::instance();
        foreach (get_archetype_roles('teacher') as $role) {
            assign_capability('local/moodle_proctor:releaseattempt', CAP_ALLOW, $role->id, $syscontext->id);
        }
        upgrade_plugin_savepoint(true, 2026101702, 'local', 'moodle_proctor');
    }

    if ($oldversion < 2026101901) {
        // The consent text used to be saved already translated to the site language. When it is still
        // the default text, clear it so each user gets the translated default from the language pack.
        $current = trim((string) get_config('local_moodle_proctor', 'consenttext'));
        $sm = get_string_manager();
        foreach (array_keys($sm->get_list_of_translations()) as $lang) {
            $default = $sm->get_string('settings_consenttext_default', 'local_moodle_proctor', null, $lang);
            if ($current !== '' && $current === trim($default)) {
                set_config('consenttext', '', 'local_moodle_proctor');
                break;
            }
        }
        upgrade_plugin_savepoint(true, 2026101901, 'local', 'moodle_proctor');
    }

    return true;
}
