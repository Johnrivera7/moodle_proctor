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
 * Runs face analysis immediately (with cron fallback) and builds live student alerts.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class analysis_processor {
    /**
     * Try immediate Python analysis after snapshot upload; cron processes leftovers.
     *
     * @param stdClass $snap Snapshot record.
     * @param storage_manager $storage Storage manager.
     * @return array Live alert fields for webservice response.
     */
    public static function process_snapshot_immediate(\stdClass $snap, storage_manager $storage): array {
        $defaults = self::empty_alert_response();

        $config = local_moodle_proctor_get_config();
        if (empty($config->pythonenabled) || empty($config->enablefaceanalysis) || empty($config->immediateanalysis)) {
            return $defaults;
        }

        if (empty($config->embeddedpython)) {
            return $defaults;
        }

        global $DB;
        $job = $DB->get_record('local_moodle_proctor_analysis', ['snapshotid' => $snap->id, 'status' => 'pending']);
        if (!$job) {
            return $defaults;
        }

        $jobpath = $storage->absolute_path($job->jobpath);
        if (!is_file($jobpath)) {
            return $defaults;
        }

        $run = python_runner::run_job($jobpath, $storage->get_basepath());
        if (!$run['success']) {
            return $defaults;
        }

        $resultpath = $storage->absolute_path($job->resultpath);
        if (!is_file($resultpath)) {
            return $defaults;
        }

        $data = json_decode(file_get_contents($resultpath), true);
        if (!is_array($data)) {
            return $defaults;
        }

        self::import_result((int) $job->snapshotid, $data, $job);

        if (empty($config->enablelivealerts)) {
            return $defaults;
        }

        return self::build_live_alert_from_result($data);
    }

    /**
     * Import analysis JSON into snapshot + incidents.
     *
     * @param int $snapshotid Snapshot id.
     * @param array $data Result payload.
     * @param \stdClass|null $job Analysis job record (updated to done if provided).
     * @return bool
     */
    public static function import_result(int $snapshotid, array $data, ?\stdClass $job = null): bool {
        global $DB;

        if (!python_runner::validate_result_payload($data, $snapshotid)) {
            return false;
        }

        $facecount = (int) ($data['face_count'] ?? -1);
        $alert = !empty($data['alert']) ? 1 : 0;

        $snap = $DB->get_record('local_moodle_proctor_snapshot', ['id' => $snapshotid]);
        if (!$snap) {
            return false;
        }

        $snap->facecount = $facecount;
        $snap->alert = $alert;
        $snap->analyzed = 1;
        $DB->update_record('local_moodle_proctor_snapshot', $snap);

        $logger = new incident_logger();
        $reason = (string) ($data['alert_reason'] ?? '');

        if ($reason === 'multiple_faces' || ($alert && $facecount > 1)) {
            $logger->log(
                (int) $snap->sessionid,
                'multiple_faces',
                incident_logger::SEVERITY_CRITICAL,
                json_encode($data, JSON_UNESCAPED_UNICODE)
            );
        } else if ($reason === 'no_face') {
            $logger->log(
                (int) $snap->sessionid,
                'no_face',
                incident_logger::SEVERITY_WARNING,
                json_encode($data, JSON_UNESCAPED_UNICODE)
            );
        } else if ($reason === 'identity_mismatch') {
            $logger->log(
                (int) $snap->sessionid,
                'identity_mismatch',
                incident_logger::SEVERITY_CRITICAL,
                json_encode($data, JSON_UNESCAPED_UNICODE)
            );
        }

        if ($job) {
            $job->status = 'done';
            $job->timeprocessed = time();
            $DB->update_record('local_moodle_proctor_analysis', $job);
        } else {
            $existing = $DB->get_record('local_moodle_proctor_analysis', ['snapshotid' => $snapshotid]);
            if ($existing && $existing->status === 'pending') {
                $existing->status = 'done';
                $existing->timeprocessed = time();
                $DB->update_record('local_moodle_proctor_analysis', $existing);
            }
        }

        return true;
    }

    /**
     * Build webservice alert payload for the student UI.
     *
     * @param array $data Analysis result.
     * @return array
     */
    public static function build_live_alert_from_result(array $data): array {
        if (empty($data['alert'])) {
            return self::empty_alert_response();
        }

        $reason = (string) ($data['alert_reason'] ?? 'unknown');
        $stringkey = 'livealert_' . $reason;
        $message = get_string($stringkey, 'local_moodle_proctor');

        if ($reason === 'identity_mismatch' && isset($data['identity_match_score'])) {
            $message = get_string('livealert_identity_mismatch_score', 'local_moodle_proctor', (object) [
                'score' => round((float) $data['identity_match_score']),
            ]);
        }

        $faces = [];
        if (!empty($data['faces']) && is_array($data['faces'])) {
            foreach ($data['faces'] as $face) {
                if (!is_array($face)) {
                    continue;
                }
                $faces[] = [
                    'x' => (int) ($face['x'] ?? 0),
                    'y' => (int) ($face['y'] ?? 0),
                    'w' => (int) ($face['w'] ?? 0),
                    'h' => (int) ($face['h'] ?? 0),
                ];
            }
        }

        return [
            'livealert' => true,
            'alerttype' => $reason,
            'alertseverity' => self::severity_for_reason($reason),
            'alertmessage' => $message,
            'facecount' => (int) ($data['face_count'] ?? 0),
            'imagewidth' => (int) ($data['image_width'] ?? 0),
            'imageheight' => (int) ($data['image_height'] ?? 0),
            'facesjson' => json_encode($faces),
        ];
    }

    /**
     * Live alert for browser-side incidents (tab, copy, paste).
     *
     * @param string $type Incident type.
     * @return array
     */
    public static function build_live_alert_for_incident(string $type): array {
        $config = local_moodle_proctor_get_config();
        if (empty($config->enablelivealerts)) {
            return self::empty_alert_response();
        }

        $stringkey = 'livealert_' . $type;
        if (!get_string_manager()->string_exists($stringkey, 'local_moodle_proctor')) {
            $stringkey = 'livealert_generic';
        }

        return [
            'livealert' => true,
            'alerttype' => $type,
            'alertseverity' => self::severity_for_incident($type),
            'alertmessage' => get_string($stringkey, 'local_moodle_proctor'),
            'facecount' => 0,
            'imagewidth' => 0,
            'imageheight' => 0,
            'facesjson' => '[]',
        ];
    }

    /**
     * Default live-alert response used when there is nothing to report.
     *
     * @return array
     */
    public static function empty_alert_response(): array {
        return [
            'livealert' => false,
            'alerttype' => '',
            'alertseverity' => 'info',
            'alertmessage' => '',
            'facecount' => 0,
            'imagewidth' => 0,
            'imageheight' => 0,
            'facesjson' => '[]',
        ];
    }

    /**
     * Map a Python alert reason to an incident severity.
     *
     * @param string $reason Alert reason from Python.
     * @return string
     */
    protected static function severity_for_reason(string $reason): string {
        if (in_array($reason, ['multiple_faces', 'identity_mismatch'], true)) {
            return incident_logger::SEVERITY_CRITICAL;
        }
        if ($reason === 'no_face') {
            return incident_logger::SEVERITY_WARNING;
        }
        return incident_logger::SEVERITY_WARNING;
    }

    /**
     * Map a client-side incident type to an incident severity.
     *
     * @param string $type Incident type.
     * @return string
     */
    protected static function severity_for_incident(string $type): string {
        if (
            in_array($type, [
            'tab_hidden', 'copy_attempt', 'paste_attempt', 'camera_off',
            'fullscreen_exit', 'multiple_displays', 'screen_share_stopped',
            'ai_tool', 'keyboard_shortcut',
            ], true)
        ) {
            return incident_logger::SEVERITY_CRITICAL;
        }
        return incident_logger::SEVERITY_WARNING;
    }
}
