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
 * Tracks Amazon Rekognition face-comparison usage, limits and admin alerts.
 *
 * Mirrors ocr_usage_manager but for the CompareFaces API (facematch log).
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class face_usage_manager {
    /** @var string Face comparison made during enrollment. */
    public const SOURCE_ENROLLMENT = 'enrollment';
    /** @var string Face comparison made from the admin face test. */
    public const SOURCE_FACETEST = 'facetest';
    /** @var string Face comparison made when entering a quiz. */
    public const SOURCE_QUIZ = 'quiz_entry';

    /**
     * Start of the current month.
     *
     * @return int Unix timestamp of current month start (site timezone).
     */
    public static function month_start(): int {
        $now = usergetdate(time());
        return make_timestamp($now['year'], $now['mon'], 1, 0, 0, 0);
    }

    /**
     * Configured monthly Rekognition call limit (0 = unlimited).
     *
     * @return int
     */
    public static function monthly_limit(): int {
        $config = local_moodle_proctor_get_config();
        return max(0, (int) ($config->rekognitionmonthlylimit ?? 1000));
    }

    /**
     * Number of calls at which the usage warning alert is sent.
     *
     * @return int
     */
    public static function alert_threshold(): int {
        $config = local_moodle_proctor_get_config();
        $limit = self::monthly_limit();
        if ($limit <= 0) {
            return 0;
        }
        $percent = min(100, max(1, (int) ($config->rekognitionalertpercent ?? 90)));
        return (int) floor($limit * $percent / 100);
    }

    /**
     * Number of billable face comparisons made this month.
     *
     * @param bool $includetests Include admin face tests.
     * @return int
     */
    public static function monthly_count(bool $includetests = true): int {
        global $DB;

        $params = ['since' => self::month_start()];
        $where = 'timecreated >= :since AND billable = 1';
        if (!$includetests) {
            $where .= ' AND istest = 0';
        }
        return (int) $DB->count_records_select('local_moodle_proctor_facematch', $where, $params);
    }

    /**
     * Number of face comparisons left this month.
     *
     * @return int
     */
    public static function remaining(): int {
        $limit = self::monthly_limit();
        if ($limit <= 0) {
            return PHP_INT_MAX;
        }
        return max(0, $limit - self::monthly_count());
    }

    /**
     * Whether the monthly face comparison limit has been reached.
     *
     * @return bool
     */
    public static function is_limit_reached(): bool {
        $limit = self::monthly_limit();
        if ($limit <= 0) {
            return false;
        }
        return self::monthly_count() >= $limit;
    }

    /**
     * Check whether another face comparison is allowed this month.
     *
     * @return string Empty if allowed, else localized error.
     */
    public static function assert_can_use(): string {
        if (!self::is_limit_reached()) {
            return '';
        }
        return get_string('rekognition_limit_exceeded', 'local_moodle_proctor', (object) [
            'used' => self::monthly_count(),
            'limit' => self::monthly_limit(),
        ]);
    }

    /**
     * Usage summary for admin UI.
     *
     * @return \stdClass
     */
    public static function usage_summary(): \stdClass {
        $limit = self::monthly_limit();
        $used = self::monthly_count();
        return (object) [
            'limit' => $limit,
            'used' => $used,
            'remaining' => $limit > 0 ? max(0, $limit - $used) : null,
            'percent' => $limit > 0 ? min(100, round($used / $limit * 100, 1)) : 0,
            'monthlabel' => userdate(self::month_start(), get_string('strftimemonthyear', 'langconfig')),
            'alertthreshold' => self::alert_threshold(),
        ];
    }

    /**
     * Persist a face comparison result (and optionally its images).
     *
     * @param array $result Result from aws_rekognition::compare_faces.
     * @param \stdClass $ctx userid, courseid, quizid, attemptid, sessionid, source, istest, provider.
     * @param storage_manager|null $storage
     * @param string $sourcebinary Raw source image bytes (ID card face) - optional.
     * @param string $targetbinary Raw target image bytes (live face) - optional.
     * @return int Log record id.
     */
    public static function record(
        array $result,
        \stdClass $ctx,
        ?storage_manager $storage = null,
        string $sourcebinary = '',
        string $targetbinary = ''
    ): int {
        global $DB, $USER;

        $config = local_moodle_proctor_get_config();
        $istest = !empty($ctx->istest) ? 1 : 0;
        $source = (string) ($ctx->source ?? self::SOURCE_ENROLLMENT);
        $billable = self::is_billable_source($source, (bool) $istest);

        $record = (object) [
            'userid' => (int) ($ctx->userid ?? $USER->id),
            'courseid' => (int) ($ctx->courseid ?? 0),
            'quizid' => (int) ($ctx->quizid ?? 0),
            'attemptid' => (int) ($ctx->attemptid ?? 0),
            'sessionid' => (int) ($ctx->sessionid ?? 0),
            'source' => $source,
            'provider' => (string) ($ctx->provider ?? ($result['provider'] ?? 'rekognition')),
            'istest' => $istest,
            'similarity' => (float) ($result['similarity'] ?? 0),
            'threshold' => (float) ($ctx->threshold ?? 0),
            'matched' => !empty($result['matched']) ? 1 : 0,
            'success' => !empty($result['ok']) ? 1 : 0,
            'httpcode' => (int) ($result['httpcode'] ?? 0),
            'billable' => $billable ? 1 : 0,
            'errormsg' => substr((string) ($result['error'] ?? ''), 0, 500),
            'sourceimg' => '',
            'targetimg' => '',
            'timecreated' => time(),
        ];

        $id = 0;
        try {
            $id = (int) $DB->insert_record('local_moodle_proctor_facematch', $record);
        } catch (\dml_exception $e) {
            debugging('Facematch log insert failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return 0;
        }

        if ($id && $storage && !empty($config->rekognitionkeeplogimages)) {
            $month = userdate(time(), '%Y%m');
            $storage->ensure_directory('facematch/' . $month);
            if (strlen($sourcebinary) > 100) {
                $rel = 'facematch/' . $month . '/match_' . $id . '_src.jpg';
                if ($storage->save_file($rel, $sourcebinary)) {
                    $DB->set_field('local_moodle_proctor_facematch', 'sourceimg', $rel, ['id' => $id]);
                }
            }
            if (strlen($targetbinary) > 100) {
                $rel = 'facematch/' . $month . '/match_' . $id . '_tgt.jpg';
                if ($storage->save_file($rel, $targetbinary)) {
                    $DB->set_field('local_moodle_proctor_facematch', 'targetimg', $rel, ['id' => $id]);
                }
            }
        }

        if ($billable) {
            self::maybe_send_alerts();
        }

        return $id;
    }

    /**
     * Whether a face comparison from this source counts towards the monthly limit.
     *
     * @param string $source
     * @param bool $istest
     * @return bool
     */
    protected static function is_billable_source(string $source, bool $istest): bool {
        $config = local_moodle_proctor_get_config();
        if ($istest && !empty($config->rekognitionexcludetests)) {
            return false;
        }
        return true;
    }

    /**
     * Send alert emails when crossing threshold or hitting limit (once per event per month).
     */
    public static function maybe_send_alerts(): void {
        $config = local_moodle_proctor_get_config();
        if (empty($config->rekognitionalertenabled)) {
            return;
        }
        $limit = self::monthly_limit();
        if ($limit <= 0) {
            return;
        }

        $used = self::monthly_count();
        $threshold = self::alert_threshold();
        $monthkey = userdate(self::month_start(), '%Y%m');

        if ($used >= $limit) {
            if (!get_config('local_moodle_proctor', 'rekalert_limit_' . $monthkey)) {
                if (self::send_alert('limit', $used, $limit)) {
                    set_config('rekalert_limit_' . $monthkey, time(), 'local_moodle_proctor');
                }
            }
            return;
        }

        if ($threshold > 0 && $used >= $threshold) {
            if (!get_config('local_moodle_proctor', 'rekalert_warn_' . $monthkey)) {
                if (self::send_alert('warn', $used, $limit)) {
                    set_config('rekalert_warn_' . $monthkey, time(), 'local_moodle_proctor');
                }
            }
        }
    }

    /**
     * Email the usage warning or limit-reached alert to the configured recipient.
     *
     * @param string $type warn|limit
     * @param int $used
     * @param int $limit
     * @return bool
     */
    protected static function send_alert(string $type, int $used, int $limit): bool {
        global $CFG, $DB;

        $email = trim((string) get_config('local_moodle_proctor', 'alertemail'));
        if ($email === '') {
            $email = trim((string) ($CFG->supportemail ?? ''));
        }
        $recipient = null;
        if ($email !== '') {
            $recipient = $DB->get_record('user', ['email' => $email, 'deleted' => 0]);
        }
        if (!$recipient) {
            $recipient = get_admin();
        }
        if (!$recipient) {
            return false;
        }

        $reporturl = (new \moodle_url('/local/moodle_proctor/face_report.php'))->out(false);
        $from = \core_user::get_noreply_user();
        if ($type === 'limit') {
            $subject = get_string('rekognition_alert_limit_subject', 'local_moodle_proctor');
            $body = get_string('rekognition_alert_limit_body', 'local_moodle_proctor', (object) [
                'used' => $used,
                'limit' => $limit,
                'reporturl' => $reporturl,
                'wwwroot' => $CFG->wwwroot,
            ]);
        } else {
            $subject = get_string('rekognition_alert_warn_subject', 'local_moodle_proctor');
            $body = get_string('rekognition_alert_warn_body', 'local_moodle_proctor', (object) [
                'used' => $used,
                'limit' => $limit,
                'percent' => $limit > 0 ? round($used / $limit * 100, 1) : 0,
                'reporturl' => $reporturl,
                'wwwroot' => $CFG->wwwroot,
            ]);
        }

        return (bool) email_to_user($recipient, $from, $subject, $body);
    }
}
