<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor\privacy;

defined('MOODLE_INTERNAL') || die();

use context;
use core_privacy\local\metadata\collection;
use core_privacy\local\request\approved_contextlist;
use core_privacy\local\request\approved_userlist;
use core_privacy\local\request\contextlist;
use core_privacy\local\request\userlist;
use core_privacy\local\request\writer;
use local_moodle_proctor\enrollment_manager;
use local_moodle_proctor\storage_manager;

/**
 * Privacy provider.
 */
class provider implements
    \core_privacy\local\metadata\provider,
    \core_privacy\local\request\plugin\provider,
    \core_privacy\local\request\core_userlist_provider {

    public static function get_metadata(collection $collection): collection {
        $collection->add_database_table('local_moodle_proctor_enroll', [
            'userid' => 'privacy:metadata:enroll:userid',
            'consentip' => 'privacy:metadata:enroll:consentip',
            'photopath' => 'privacy:metadata:enroll:photopath',
            'idphotopath' => 'privacy:metadata:enroll:idphotopath',
            'idrut' => 'privacy:metadata:enroll:idrut',
            'faceverified' => 'privacy:metadata:enroll:faceverified',
            'facematchscore' => 'privacy:metadata:enroll:facematchscore',
            'verifydetail' => 'privacy:metadata:enroll:verifydetail',
        ], 'privacy:metadata:enroll');
        $collection->add_database_table('local_moodle_proctor_session', [
            'userid' => 'privacy:metadata:session:userid',
            'timestarted' => 'privacy:metadata:session:timestarted',
        ], 'privacy:metadata:session');
        $collection->add_database_table('local_moodle_proctor_snapshot', [
            'filepath' => 'privacy:metadata:snapshot:filepath',
        ], 'privacy:metadata:snapshot');
        $collection->add_database_table('local_moodle_proctor_incident', [
            'type' => 'privacy:metadata:incident:type',
            'detail' => 'privacy:metadata:incident:detail',
        ], 'privacy:metadata:incident');
        $collection->add_database_table('local_moodle_proctor_analysis', [
            'snapshotid' => 'privacy:metadata:analysis:snapshotid',
        ], 'privacy:metadata:analysis');
        $collection->add_database_table('local_moodle_proctor_violation', [
            'userid' => 'privacy:metadata:violation:userid',
            'reason' => 'privacy:metadata:violation:reason',
            'evidencepath' => 'privacy:metadata:violation:evidencepath',
            'releasenote' => 'privacy:metadata:violation:releasenote',
        ], 'privacy:metadata:violation');
        $collection->add_database_table('local_moodle_proctor_facematch', [
            'userid' => 'privacy:metadata:facematch:userid',
            'similarity' => 'privacy:metadata:facematch:similarity',
        ], 'privacy:metadata:facematch');
        $collection->add_database_table('local_moodle_proctor_ocr_log', [
            'userid' => 'privacy:metadata:ocr_log:userid',
            'rut' => 'privacy:metadata:ocr_log:rut',
        ], 'privacy:metadata:ocr_log');
        return $collection;
    }

    /** @var string[] Tables with (userid, courseid) holding a user's data in a course. */
    protected const USER_COURSE_TABLES = [
        'local_moodle_proctor_session',
        'local_moodle_proctor_enroll',
        'local_moodle_proctor_violation',
        'local_moodle_proctor_facematch',
        'local_moodle_proctor_ocr_log',
    ];

    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        foreach (self::USER_COURSE_TABLES as $table) {
            $sql = "SELECT ctx.id
                      FROM {context} ctx
                      JOIN {" . $table . "} t ON t.courseid = ctx.instanceid
                     WHERE ctx.contextlevel = :courselevel AND t.userid = :userid";
            $contextlist->add_from_sql($sql, ['courselevel' => CONTEXT_COURSE, 'userid' => $userid]);
        }
        return $contextlist;
    }

    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel !== CONTEXT_COURSE) {
                continue;
            }
            $where = ['userid' => $userid, 'courseid' => $context->instanceid];
            $data = (object) [
                'sessions' => array_values($DB->get_records('local_moodle_proctor_session', $where)),
                'enrollment' => array_values($DB->get_records('local_moodle_proctor_enroll', $where)),
                'violations' => array_values($DB->get_records('local_moodle_proctor_violation', $where)),
            ];
            if ($data->sessions || $data->enrollment || $data->violations) {
                writer::with_context($context)->export_data([get_string('pluginname', 'local_moodle_proctor')], $data);
            }
        }
    }

    /**
     * Delete everything (rows and stored images) matching the conditions.
     *
     * @param array $conditions courseid, optionally userid.
     */
    protected static function delete_where(array $conditions): void {
        global $DB;
        $storage = new storage_manager();
        $ready = $storage->is_ready();

        foreach ($DB->get_records('local_moodle_proctor_session', $conditions) as $session) {
            foreach ($DB->get_records('local_moodle_proctor_snapshot', ['sessionid' => $session->id]) as $snap) {
                if ($ready && !empty($snap->filepath)) {
                    $storage->delete_file($snap->filepath);
                }
                $DB->delete_records('local_moodle_proctor_analysis', ['snapshotid' => $snap->id]);
            }
            $DB->delete_records('local_moodle_proctor_snapshot', ['sessionid' => $session->id]);
            $DB->delete_records('local_moodle_proctor_incident', ['sessionid' => $session->id]);
        }
        $DB->delete_records('local_moodle_proctor_session', $conditions);

        foreach ($DB->get_records('local_moodle_proctor_violation', $conditions) as $violation) {
            if ($ready && !empty($violation->evidencepath)) {
                $storage->delete_file($violation->evidencepath);
            }
        }
        $DB->delete_records('local_moodle_proctor_violation', $conditions);

        foreach ($DB->get_records('local_moodle_proctor_enroll', $conditions) as $enroll) {
            enrollment_manager::delete_files($enroll);
        }
        $DB->delete_records('local_moodle_proctor_enroll', $conditions);

        foreach ($DB->get_records('local_moodle_proctor_facematch', $conditions) as $match) {
            foreach ([(string) ($match->sourceimg ?? ''), (string) ($match->targetimg ?? '')] as $path) {
                if ($ready && $path !== '') {
                    $storage->delete_file($path);
                }
            }
        }
        $DB->delete_records('local_moodle_proctor_facematch', $conditions);

        foreach ($DB->get_records('local_moodle_proctor_ocr_log', $conditions) as $log) {
            if ($ready && !empty($log->imagerelpath)) {
                $storage->delete_file($log->imagerelpath);
            }
        }
        $DB->delete_records('local_moodle_proctor_ocr_log', $conditions);
    }

    public static function delete_data_for_all_users_in_context(context $context): void {
        if ($context->contextlevel !== CONTEXT_COURSE) {
            return;
        }
        self::delete_where(['courseid' => $context->instanceid]);
    }

    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel !== CONTEXT_COURSE) {
                continue;
            }
            self::delete_where(['userid' => $userid, 'courseid' => $context->instanceid]);
        }
    }

    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel !== CONTEXT_COURSE) {
            return;
        }
        foreach (self::USER_COURSE_TABLES as $table) {
            $userlist->add_from_sql('userid', "SELECT userid FROM {" . $table . "} WHERE courseid = :courseid",
                ['courseid' => $context->instanceid]);
        }
    }

    public static function delete_data_for_users(approved_userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel !== CONTEXT_COURSE) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            self::delete_where(['userid' => (int) $userid, 'courseid' => $context->instanceid]);
        }
    }
}
