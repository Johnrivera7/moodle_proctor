<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Monitors stale analysis jobs and emails administrators.
 */
class queue_monitor {

    /**
     * Check for jobs pending longer than configured threshold; notify admin once per cooldown.
     *
     * @param storage_manager $storage Storage manager.
     */
    public static function check_and_notify(storage_manager $storage): void {
        $config = local_moodle_proctor_get_config();
        if (empty($config->pythonenabled) || empty($config->alertadminqueue)) {
            return;
        }

        $staleminutes = max(5, (int) ($config->queuestaleminutes ?? 15));
        $cooldown = max(3600, (int) ($config->queuealertcooldown ?? 3600));
        $lastalert = (int) get_config('local_moodle_proctor', 'lastqueuealert');
        if ($lastalert && (time() - $lastalert) < $cooldown) {
            return;
        }

        global $DB;
        $threshold = time() - ($staleminutes * 60);
        $stale = $DB->count_records_select(
            'local_moodle_proctor_analysis',
            'status = ? AND timecreated < ?',
            ['pending', $threshold]
        );

        if ($stale < 1) {
            return;
        }

        $oldest = $DB->get_field_sql(
            'SELECT MIN(timecreated) FROM {local_moodle_proctor_analysis} WHERE status = ?',
            ['pending']
        );

        if (self::send_admin_alert((int) $stale, (int) $oldest, $staleminutes)) {
            set_config('lastqueuealert', time(), 'local_moodle_proctor');
        }
    }

    /**
     * @param int $count Stale job count.
     * @param int $oldest Unix timestamp of oldest pending job.
     * @param int $staleminutes Configured stale threshold.
     * @return bool
     */
    protected static function send_admin_alert(int $count, int $oldest, int $staleminutes): bool {
        global $CFG, $DB;

        $email = trim((string) get_config('local_moodle_proctor', 'alertemail'));
        if ($email === '') {
            $email = trim((string) ($CFG->supportemail ?? ''));
        }
        if ($email === '') {
            $admin = get_admin();
            if (!$admin) {
                return false;
            }
            $email = $admin->email;
            $recipient = $admin;
        } else {
            $recipient = $DB->get_record('user', ['email' => $email, 'deleted' => 0]);
            if (!$recipient) {
                $recipient = get_admin();
            }
        }

        if (!$recipient) {
            return false;
        }

        $from = \core_user::get_noreply_user();
        $subject = get_string('queue_alert_subject', 'local_moodle_proctor', (object) ['count' => $count]);
        $body = get_string('queue_alert_body', 'local_moodle_proctor', (object) [
            'count' => $count,
            'minutes' => $staleminutes,
            'oldest' => userdate($oldest),
            'wwwroot' => $CFG->wwwroot,
        ]);

        return (bool) email_to_user($recipient, $from, $subject, $body);
    }
}
