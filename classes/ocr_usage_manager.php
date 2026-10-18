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
 * Tracks Google Cloud Vision OCR usage, limits and admin alerts.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class ocr_usage_manager {
    /** @var string OCR call made during enrollment. */
    public const SOURCE_ENROLLMENT = 'enrollment';
    /** @var string OCR call made from the admin Vision test. */
    public const SOURCE_VISION_TEST = 'vision_test';
    /** @var string API connectivity check. */
    public const SOURCE_PING = 'ping';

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
     * Configured monthly Google Vision call limit (0 = unlimited).
     *
     * @return int
     */
    public static function monthly_limit(): int {
        $config = local_moodle_proctor_get_config();
        return max(0, (int) ($config->googlevisionmonthlylimit ?? 1000));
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
        $percent = min(100, max(1, (int) ($config->googlevisionalertpercent ?? 90)));
        return (int) floor($limit * $percent / 100);
    }

    /**
     * Number of billable Google Vision calls made this month.
     *
     * @param bool $includetests Include admin vision tests.
     * @return int
     */
    public static function monthly_count(bool $includetests = true): int {
        global $DB;

        $params = ['since' => self::month_start()];
        $where = 'timecreated >= :since AND billable = 1';
        if (!$includetests) {
            $where .= ' AND istest = 0';
        }
        return (int) $DB->count_records_select('local_moodle_proctor_ocr_log', $where, $params);
    }

    /**
     * Number of Google Vision calls left this month.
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
     * Whether the monthly Google Vision limit has been reached.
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
     * Check whether another Google Vision call is allowed this month.
     *
     * @return string Empty if allowed, else localized error.
     */
    public static function assert_can_use(): string {
        if (!self::is_limit_reached()) {
            return '';
        }
        $limit = self::monthly_limit();
        $used = self::monthly_count();
        return get_string('vision_limit_exceeded', 'local_moodle_proctor', (object) [
            'used' => $used,
            'limit' => $limit,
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
     * Log a Google Vision OCR call (and optionally its image).
     *
     * @param array $vision Result from google_vision_ocr.
     * @param \stdClass $ctx userid, courseid, istest, source.
     * @param storage_manager $storage
     * @param string $imagepath Absolute path to source image (optional).
     * @return int Log record id.
     */
    public static function record_vision_call(
        array $vision,
        \stdClass $ctx,
        storage_manager $storage,
        string $imagepath = ''
    ): int {
        global $DB, $USER;

        $config = local_moodle_proctor_get_config();
        $istest = !empty($ctx->istest) ? 1 : 0;
        $source = (string) ($ctx->source ?? self::SOURCE_ENROLLMENT);
        $billable = self::is_billable_source($source);

        $data = $vision['data'] ?? [];
        $record = (object) [
            'userid' => (int) ($ctx->userid ?? $USER->id),
            'courseid' => (int) ($ctx->courseid ?? 0),
            'istest' => $istest,
            'source' => $source,
            'engine' => 'google-vision',
            'success' => !empty($vision['success']) ? 1 : 0,
            'httpcode' => (int) ($vision['httpcode'] ?? 0),
            'billable' => $billable ? 1 : 0,
            'rut' => substr((string) ($data['rut'] ?? ''), 0, 12),
            'fullname' => substr((string) ($data['fullname'] ?? ''), 0, 255),
            'errormsg' => substr((string) ($vision['error'] ?? ''), 0, 500),
            'resultjson' => json_encode([
                'data' => $data,
                'rawtext' => $vision['rawtext'] ?? '',
            ], JSON_UNESCAPED_UNICODE),
            'imagerelpath' => '',
            'timecreated' => time(),
        ];

        $id = 0;
        try {
            $id = (int) $DB->insert_record('local_moodle_proctor_ocr_log', $record);
        } catch (\dml_exception $e) {
            debugging('OCR log insert failed: ' . $e->getMessage(), DEBUG_DEVELOPER);
            return 0;
        }

        if ($id && !empty($config->googlevisionkeeplogimages) && $imagepath !== '' && is_readable($imagepath)) {
            $binary = file_get_contents($imagepath);
            if ($binary !== false && strlen($binary) > 100) {
                $month = userdate(time(), '%Y%m');
                $relpath = 'ocr_log/' . $month . '/log_' . $id . '.jpg';
                $storage->ensure_directory('ocr_log/' . $month);
                if ($storage->save_file($relpath, $binary)) {
                    $DB->set_field('local_moodle_proctor_ocr_log', 'imagerelpath', $relpath, ['id' => $id]);
                }
            }
        }

        if ($billable) {
            self::maybe_send_alerts();
        }

        return $id;
    }

    /**
     * Whether a Google Vision call from this source counts towards the monthly limit.
     *
     * @param string $source
     * @return bool
     */
    protected static function is_billable_source(string $source): bool {
        $config = local_moodle_proctor_get_config();
        if ($source === self::SOURCE_PING) {
            return !empty($config->googlevisioncountping);
        }
        if ($source === self::SOURCE_VISION_TEST && !empty($config->googlevisionexcludetests)) {
            return false;
        }
        return true;
    }

    /**
     * Send alert emails when crossing threshold or hitting limit (once per event per month).
     */
    public static function maybe_send_alerts(): void {
        $config = local_moodle_proctor_get_config();
        if (empty($config->googlevisionalertenabled)) {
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
            $last = get_config('local_moodle_proctor', 'visionalert_limit_' . $monthkey);
            if (!$last) {
                if (self::send_alert('limit', $used, $limit)) {
                    set_config('visionalert_limit_' . $monthkey, time(), 'local_moodle_proctor');
                }
            }
            return;
        }

        if ($threshold > 0 && $used >= $threshold) {
            $last = get_config('local_moodle_proctor', 'visionalert_warn_' . $monthkey);
            if (!$last) {
                if (self::send_alert('warn', $used, $limit)) {
                    set_config('visionalert_warn_' . $monthkey, time(), 'local_moodle_proctor');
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
        if ($email === '') {
            $admin = get_admin();
            if (!$admin) {
                return false;
            }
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

        $reporturl = (new \moodle_url('/local/moodle_proctor/ocr_report.php'))->out(false);
        $from = \core_user::get_noreply_user();
        if ($type === 'limit') {
            $subject = get_string('vision_alert_limit_subject', 'local_moodle_proctor');
            $body = get_string('vision_alert_limit_body', 'local_moodle_proctor', (object) [
                'used' => $used,
                'limit' => $limit,
                'reporturl' => $reporturl,
                'wwwroot' => $CFG->wwwroot,
            ]);
        } else {
            $subject = get_string('vision_alert_warn_subject', 'local_moodle_proctor');
            $body = get_string('vision_alert_warn_body', 'local_moodle_proctor', (object) [
                'used' => $used,
                'limit' => $limit,
                'percent' => $limit > 0 ? round($used / $limit * 100, 1) : 0,
                'reporturl' => $reporturl,
                'wwwroot' => $CFG->wwwroot,
            ]);
        }

        return (bool) email_to_user($recipient, $from, $subject, $body);
    }

    /**
     * Field labels for parsed ID data tables.
     *
     * @return array<string, string>
     */
    public static function parsed_field_labels(): array {
        return [
            'rutdisplay' => get_string('identity_ocr_rut_label', 'local_moodle_proctor'),
            'rutvalid' => get_string('vision_test_rutvalid', 'local_moodle_proctor'),
            'apellidos' => get_string('identity_zone_apellidos', 'local_moodle_proctor'),
            'nombres' => get_string('identity_zone_nombres', 'local_moodle_proctor'),
            'fullname' => get_string('identity_ocr_name_label', 'local_moodle_proctor'),
            'birthdate' => get_string('identity_zone_fechanac', 'local_moodle_proctor'),
            'nacionalidad' => get_string('identity_zone_nacionalidad', 'local_moodle_proctor'),
            'sexo' => get_string('identity_zone_sexo', 'local_moodle_proctor'),
            'numdoc' => get_string('identity_zone_numdoc', 'local_moodle_proctor'),
            'fechaemision' => get_string('identity_zone_fechaemision', 'local_moodle_proctor'),
            'fechavenc' => get_string('identity_zone_fechavenc', 'local_moodle_proctor'),
            'engine' => get_string('vision_test_engine', 'local_moodle_proctor'),
        ];
    }

    /**
     * Turn parsed ID fields into label/value rows for display, skipping empty ones.
     *
     * @param array $data Parsed ID fields.
     * @return array<int, array{label: string, value: string}>
     */
    public static function format_parsed_rows(array $data): array {
        $rows = [];
        foreach (self::parsed_field_labels() as $key => $label) {
            if ($key === 'rutvalid') {
                if (!array_key_exists('rutvalid', $data)) {
                    continue;
                }
                $val = !empty($data['rutvalid']) ? get_string('yes') : get_string('no');
            } else {
                $val = trim((string) ($data[$key] ?? ''));
            }
            if ($val === '') {
                continue;
            }
            $rows[] = ['label' => $label, 'value' => $val];
        }
        return $rows;
    }
}
