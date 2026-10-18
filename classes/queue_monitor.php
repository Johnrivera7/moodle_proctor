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

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Monitors stale analysis jobs and emails administrators.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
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
     * Email an alert about stale analysis jobs to the configured recipient.
     *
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
