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

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Per-quiz reaction to each kind of incident: only record, notify staff, or block the attempt,
 * once it happened a given number of times. Stored as JSON in quizaccess_moodle_proctor.rules
 * and edited in the quiz settings ("Supervisión" section).
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class quiz_rules {
    /** @var string Only keep it in the incident log. */
    public const ACTION_LOG = 'log';
    /** @var string Record a violation and notify staff and the student; the attempt continues. */
    public const ACTION_NOTIFY = 'notify';
    /** @var string Record a violation, notify, and block the attempt until a teacher releases it. */
    public const ACTION_BLOCK = 'block';

    /**
     * Rule keys and the incident types each one counts.
     * Face rules (multiple_faces, identity_mismatch, no_face) come from the camera checks.
     */
    public const RULE_INCIDENTS = [
        'multiple_faces' => ['multiple_faces'],
        'identity_mismatch' => ['identity_mismatch'],
        'no_face' => ['no_face'],
        'tab_switch' => ['tab_hidden', 'focus_lost', 'browser_left'],
        'ai_tool' => ['ai_tool'],
        'copy_paste' => ['copy_attempt', 'paste_attempt', 'keyboard_shortcut'],
        'screen' => ['fullscreen_exit', 'screen_share_stopped', 'multiple_displays'],
        'incident_total' => [],
    ];

    /**
     * Defaults for quizzes that never saved rules. Face rules follow the site settings.
     *
     * @return array key => ['action' => string, 'after' => int]
     */
    public static function defaults(): array {
        $config = local_moodle_proctor_get_config();
        $face = (string) ($config->violationaction ?? 'block') === 'block' ? self::ACTION_BLOCK : self::ACTION_NOTIFY;
        return [
            'multiple_faces' => ['action' => $face, 'after' => 1],
            'identity_mismatch' => ['action' => $face, 'after' => 1],
            'no_face' => ['action' => self::ACTION_NOTIFY, 'after' => max(1, (int) ($config->nofacetolerance ?? 2))],
            'tab_switch' => ['action' => self::ACTION_NOTIFY, 'after' => 3],
            'ai_tool' => ['action' => self::ACTION_BLOCK, 'after' => 1],
            'copy_paste' => ['action' => self::ACTION_LOG, 'after' => 5],
            'screen' => ['action' => self::ACTION_NOTIFY, 'after' => 3],
            'incident_total' => ['action' => self::ACTION_LOG, 'after' => 10],
        ];
    }

    /**
     * Rules of a quiz, merged over the defaults.
     *
     * @param int $quizid
     * @return array key => ['action' => string, 'after' => int]
     */
    public static function for_quiz(int $quizid): array {
        global $DB;
        $rules = self::defaults();
        if ($quizid <= 0 || !$DB->get_manager()->table_exists('quizaccess_moodle_proctor')) {
            return $rules;
        }
        $json = $DB->get_field('quizaccess_moodle_proctor', 'rules', ['quizid' => $quizid]);
        $saved = $json ? json_decode((string) $json, true) : null;
        return is_array($saved) ? self::clean($saved, $rules) : $rules;
    }

    /**
     * Keep only known keys and valid values.
     *
     * @param array $input
     * @param array|null $base
     * @return array
     */
    public static function clean(array $input, ?array $base = null): array {
        $rules = $base ?? self::defaults();
        $actions = [self::ACTION_LOG, self::ACTION_NOTIFY, self::ACTION_BLOCK];
        foreach ($rules as $key => $rule) {
            if (!isset($input[$key]) || !is_array($input[$key])) {
                continue;
            }
            if (in_array($input[$key]['action'] ?? '', $actions, true)) {
                $rules[$key]['action'] = $input[$key]['action'];
            }
            if (isset($input[$key]['after'])) {
                $rules[$key]['after'] = max(1, min(100, (int) $input[$key]['after']));
            }
        }
        return $rules;
    }

    /**
     * Rule a browser incident type belongs to, if any.
     *
     * @param string $type
     * @return string|null
     */
    public static function rule_for_incident(string $type): ?string {
        foreach (self::RULE_INCIDENTS as $key => $types) {
            if (in_array($type, $types, true)) {
                return $key;
            }
        }
        return null;
    }

    /**
     * After a browser incident is logged: apply its rule and the total-incidents rule.
     *
     * @param \stdClass $session
     * @param string $type Incident type just logged.
     * @param string $severity
     * @return \stdClass|null Violation recorded, if any.
     */
    public static function evaluate_incident(\stdClass $session, string $type, string $severity): ?\stdClass {
        global $DB;
        if ($severity === incident_logger::SEVERITY_INFO) {
            return null;
        }
        $rules = self::for_quiz((int) $session->quizid);
        $violation = null;

        $key = self::rule_for_incident($type);
        if ($key !== null && !in_array($key, ['multiple_faces', 'identity_mismatch', 'no_face'], true)) {
            [$insql, $params] = $DB->get_in_or_equal(self::RULE_INCIDENTS[$key], SQL_PARAMS_NAMED);
            $params['sessionid'] = (int) $session->id;
            $params['info'] = incident_logger::SEVERITY_INFO;
            $count = $DB->count_records_select(
                'local_moodle_proctor_incident',
                "sessionid = :sessionid AND severity <> :info AND type $insql",
                $params
            );
            $violation = self::apply($session, $key, $rules[$key], $count, ['incident' => $type, 'count' => $count]);
        }

        $totalviolation = self::evaluate_total($session, $rules);
        return $violation ?? $totalviolation;
    }

    /**
     * "Total of critical incidents" rule, any kind (browser or camera).
     *
     * @param \stdClass $session
     * @param array|null $rules
     * @return \stdClass|null
     */
    public static function evaluate_total(\stdClass $session, ?array $rules = null): ?\stdClass {
        global $DB;
        $rules = $rules ?? self::for_quiz((int) $session->quizid);
        $total = $DB->count_records(
            'local_moodle_proctor_incident',
            ['sessionid' => (int) $session->id, 'severity' => incident_logger::SEVERITY_CRITICAL]
        );
        return self::apply($session, 'incident_total', $rules['incident_total'], $total, ['count' => $total]);
    }

    /**
     * Record a violation when the count reaches the rule's threshold (and again every
     * "after" more occurrences), unless the action is only to log.
     *
     * @param \stdClass $session
     * @param string $key
     * @param array $rule
     * @param int $count
     * @param array $detail
     * @param int $snapshotid
     * @param string $evidence
     * @return \stdClass|null
     */
    public static function apply(
        \stdClass $session,
        string $key,
        array $rule,
        int $count,
        array $detail,
        int $snapshotid = 0,
        string $evidence = ''
    ): ?\stdClass {
        $after = max(1, (int) $rule['after']);
        if ($rule['action'] === self::ACTION_LOG || $count < $after || $count % $after !== 0) {
            return null;
        }
        if ($evidence === '') {
            [$snapshotid, $evidence] = self::latest_snapshot($session);
        }
        return violation_manager::record($session, $key, $snapshotid, $evidence, $detail + [
            'threshold' => $after,
        ], $rule['action'] === self::ACTION_BLOCK);
    }

    /**
     * Most recent camera photo of the session, used as context for browser incidents.
     *
     * @param \stdClass $session
     * @return array [snapshotid, jpeg bytes]
     */
    protected static function latest_snapshot(\stdClass $session): array {
        global $DB;
        $snaps = $DB->get_records(
            'local_moodle_proctor_snapshot',
            ['sessionid' => (int) $session->id],
            'sequence DESC',
            'id, filepath',
            0,
            1
        );
        $snap = $snaps ? reset($snaps) : null;
        if (!$snap) {
            return [0, ''];
        }
        $data = (new storage_manager())->read_file($snap->filepath);
        return [(int) $snap->id, $data ?? ''];
    }
}
