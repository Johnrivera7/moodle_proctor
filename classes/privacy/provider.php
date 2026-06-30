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
        return $collection;
    }

    public static function get_contexts_for_userid(int $userid): contextlist {
        $contextlist = new contextlist();
        $sql = "SELECT ctx.id
                  FROM {context} ctx
                  JOIN {local_moodle_proctor_session} s ON s.courseid = ctx.instanceid
                 WHERE ctx.contextlevel = :courselevel AND s.userid = :userid";
        $contextlist->add_from_sql($sql, [
            'courselevel' => CONTEXT_COURSE,
            'userid' => $userid,
        ]);
        return $contextlist;
    }

    public static function export_user_data(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel !== CONTEXT_COURSE) {
                continue;
            }
            $sessions = $DB->get_records('local_moodle_proctor_session', [
                'userid' => $userid,
                'courseid' => $context->instanceid,
            ]);
            if ($sessions) {
                writer::with_context($context)->export_data(
                    [get_string('pluginname', 'local_moodle_proctor')],
                    (object) ['sessions' => array_values($sessions)]
                );
            }
        }
    }

    public static function delete_data_for_all_users_in_context(context $context): void {
        global $DB;
        if ($context->contextlevel !== CONTEXT_COURSE) {
            return;
        }
        $courseid = $context->instanceid;
        $sessions = $DB->get_records('local_moodle_proctor_session', ['courseid' => $courseid]);
        foreach ($sessions as $session) {
            $DB->delete_records('local_moodle_proctor_incident', ['sessionid' => $session->id]);
            $DB->delete_records('local_moodle_proctor_analysis', ['snapshotid' => $session->id]);
            $DB->delete_records('local_moodle_proctor_snapshot', ['sessionid' => $session->id]);
        }
        $DB->delete_records('local_moodle_proctor_session', ['courseid' => $courseid]);
        $DB->delete_records('local_moodle_proctor_enroll', ['courseid' => $courseid]);
    }

    public static function delete_data_for_user(approved_contextlist $contextlist): void {
        global $DB;
        $userid = $contextlist->get_user()->id;
        foreach ($contextlist->get_contexts() as $context) {
            if ($context->contextlevel !== CONTEXT_COURSE) {
                continue;
            }
            $DB->delete_records('local_moodle_proctor_enroll', [
                'userid' => $userid,
                'courseid' => $context->instanceid,
            ]);
            $sessions = $DB->get_records('local_moodle_proctor_session', [
                'userid' => $userid,
                'courseid' => $context->instanceid,
            ]);
            foreach ($sessions as $session) {
                $DB->delete_records('local_moodle_proctor_incident', ['sessionid' => $session->id]);
                $snaps = $DB->get_records('local_moodle_proctor_snapshot', ['sessionid' => $session->id]);
                foreach ($snaps as $snap) {
                    $DB->delete_records('local_moodle_proctor_analysis', ['snapshotid' => $snap->id]);
                }
                $DB->delete_records('local_moodle_proctor_snapshot', ['sessionid' => $session->id]);
                $DB->delete_records('local_moodle_proctor_session', ['id' => $session->id]);
            }
        }
    }

    public static function get_users_in_context(userlist $userlist): void {
        $context = $userlist->get_context();
        if ($context->contextlevel !== CONTEXT_COURSE) {
            return;
        }
        $sql = "SELECT userid FROM {local_moodle_proctor_session} WHERE courseid = :courseid";
        $userlist->add_from_sql('userid', $sql, ['courseid' => $context->instanceid]);
    }

    public static function delete_data_for_users(approved_userlist $userlist): void {
        global $DB;
        $context = $userlist->get_context();
        if ($context->contextlevel !== CONTEXT_COURSE) {
            return;
        }
        foreach ($userlist->get_userids() as $userid) {
            $contextlist = new approved_contextlist($userlist->get_user(), 'local_moodle_proctor', [$context->id]);
            self::delete_data_for_user($contextlist);
        }
    }
}
