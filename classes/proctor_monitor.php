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
 * Quiz snapshot check, in the same request as the upload (real time):
 * count faces, confirm it is the enrolled person with the configured engine, and turn
 * problems into incidents, live alerts and (when configured) a server-side block.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class proctor_monitor {
    /**
     * Can snapshots be analysed synchronously (otherwise they go to the Python queue)?
     *
     * @return bool
     */
    public static function can_analyse_now(): bool {
        $config = local_moodle_proctor_get_config();
        if (empty($config->enablefaceanalysis)) {
            return false;
        }
        return face_matcher::local_available() || face_matcher::rekognition_available();
    }

    /**
     * Analyse one snapshot.
     *
     * @param \stdClass $session
     * @param \stdClass $snap Snapshot record.
     * @param string $binary JPEG bytes.
     * @param bool $facesonly Only count faces with the local engine (frequent free check, no identity).
     * @return array Alert fields (see external\upload_snapshot::alert_return_structure) plus identity/block fields.
     */
    public static function analyse(\stdClass $session, \stdClass $snap, string $binary, bool $facesonly = false): array {
        global $DB;
        $config = local_moodle_proctor_get_config();
        $out = analysis_processor::empty_alert_response() + self::empty_status();

        $reference = '';
        if (!$facesonly && !empty($config->requirequizidentity)) {
            $enroll = (new enrollment_manager())->find((int) $session->userid, (int) $session->courseid);
            $refpath = $enroll ? enrollment_manager::quiz_reference_path($enroll) : '';
            $reference = $refpath !== '' ? ((new storage_manager())->read_file($refpath) ?? '') : '';
        }

        $logctx = (object) [
            'userid' => (int) $session->userid,
            'courseid' => (int) $session->courseid,
            'quizid' => (int) $session->quizid,
            'attemptid' => (int) $session->attemptid,
            'sessionid' => (int) $session->id,
            'source' => face_usage_manager::SOURCE_QUIZ,
        ];
        if ($reference !== '') {
            $result = face_matcher::compare($reference, $binary, $logctx);
            $identitychecked = !empty($result['ok']) && $result['facecount'] !== 0;
        } else {
            // No reference (identity check off or no enrollment photo): count faces only.
            $result = self::count_only($binary);
            $identitychecked = false;
        }
        if (empty($result['ok'])) {
            // No engine could decide: keep the snapshot for the queue/cron path.
            return $out;
        }

        $facecount = (int) $result['facecount'];
        $reason = 'ok';
        if ($facecount === 0) {
            $reason = 'no_face';
        } else if ($facecount > 1) {
            $reason = 'multiple_faces';
        } else if ($identitychecked && empty($result['matched'])) {
            $reason = 'identity_mismatch';
        }

        $snap->facecount = $facecount;
        $snap->alert = $reason === 'ok' ? 0 : 1;
        $snap->analyzed = 1;
        $DB->update_record('local_moodle_proctor_snapshot', $snap);

        $detail = [
            'engine' => $result['provider'],
            'confirmed' => !empty($result['confirmed']),
            'similarity' => $identitychecked ? (float) $result['similarity'] : null,
            'threshold' => (float) $result['threshold'],
            'facecount' => $facecount,
            'reference' => (string) ($config->quizreference ?? 'face'),
        ];
        if ($reason !== 'ok') {
            $severity = $reason === 'no_face' ? incident_logger::SEVERITY_WARNING : incident_logger::SEVERITY_CRITICAL;
            (new incident_logger())->log((int) $session->id, $reason, $severity, json_encode($detail, JSON_UNESCAPED_UNICODE));
        }

        $out['facecount'] = max(0, $facecount);
        $out['identitychecked'] = $identitychecked;
        $out['identitymatched'] = $identitychecked && !empty($result['matched']);
        $out['similarity'] = $identitychecked ? (float) $result['similarity'] : 0.0;

        $violation = self::apply_rule($session, $reason, (int) $snap->id, $binary, $detail);
        if ($reason !== 'ok' && $reason !== 'no_face') {
            $violation = quiz_rules::evaluate_total($session) ?? $violation;
        }
        if (
            $violation && ((int) $violation->status === violation_manager::STATUS_BLOCKED
                || violation_manager::get_block((int) $session->attemptid))
        ) {
            $out['blocked'] = true;
            $out['blockmessage'] = violation_manager::block_message($violation);
        }

        // One isolated capture without a face (looking down, camera adjusting) is recorded but
        // not alerted; the student is warned from the second consecutive one.
        $alertable = $reason !== 'ok' && ($reason !== 'no_face' || self::consecutive_no_face($session) >= 2);
        if ($alertable && !empty($config->enablelivealerts)) {
            $data = [
                'alert' => true,
                'alert_reason' => $reason,
                'face_count' => $facecount,
                'faces' => $result['faces'],
                'image_width' => $result['imagewidth'],
                'image_height' => $result['imageheight'],
            ];
            if ($reason === 'identity_mismatch') {
                $data['identity_match_score'] = $result['similarity'];
            }
            $out = array_merge($out, analysis_processor::build_live_alert_from_result($data));
        }
        return $out;
    }

    /**
     * Status fields always present in the upload response.
     *
     * @return array
     */
    public static function empty_status(): array {
        return [
            'identitychecked' => false,
            'identitymatched' => false,
            'similarity' => 0.0,
            'blocked' => false,
            'blockmessage' => '',
        ];
    }

    /**
     * Status of an attempt that is already blocked (no further analysis or paid calls).
     *
     * @param \stdClass $violation
     * @return array
     */
    public static function blocked_status(\stdClass $violation): array {
        return array_merge(analysis_processor::empty_alert_response(), self::empty_status(), [
            'blocked' => true,
            'blockmessage' => violation_manager::block_message($violation),
        ]);
    }

    /**
     * Apply the quiz's rule for a camera finding. Multiple faces and a different person count
     * each occurrence; "no face" counts consecutive snapshots without anybody (the student may
     * have looked away for a moment).
     *
     * @param \stdClass $session
     * @param string $reason ok, no_face, multiple_faces or identity_mismatch.
     * @param int $snapshotid
     * @param string $binary
     * @param array $detail
     * @return \stdClass|null Violation, if one was recorded.
     */
    protected static function apply_rule(
        \stdClass $session,
        string $reason,
        int $snapshotid,
        string $binary,
        array $detail
    ): ?\stdClass {
        global $DB;
        if (!in_array($reason, ['multiple_faces', 'identity_mismatch', 'no_face'], true)) {
            return null;
        }
        $rule = quiz_rules::for_quiz((int) $session->quizid)[$reason];
        if ($reason === 'no_face') {
            $count = self::consecutive_no_face($session);
        } else {
            $count = $DB->count_records('local_moodle_proctor_incident', ['sessionid' => (int) $session->id, 'type' => $reason]);
        }
        return quiz_rules::apply($session, $reason, $rule, $count, $detail + ['count' => $count], $snapshotid, $binary);
    }

    /**
     * Consecutive analysed snapshots, most recent first, with nobody in front of the camera.
     *
     * @param \stdClass $session
     * @return int
     */
    protected static function consecutive_no_face(\stdClass $session): int {
        global $DB;
        $recent = $DB->get_records(
            'local_moodle_proctor_snapshot',
            ['sessionid' => (int) $session->id, 'analyzed' => 1],
            'sequence DESC',
            'id, facecount',
            0,
            100
        );
        $count = 0;
        foreach ($recent as $s) {
            if ((int) $s->facecount !== 0) {
                break;
            }
            $count++;
        }
        return $count;
    }

    /**
     * Face count without a reference, local engine only (free).
     *
     * @param string $binary
     * @return array face_matcher-like result.
     */
    protected static function count_only(string $binary): array {
        $out = ['ok' => false, 'matched' => false, 'similarity' => 0.0, 'threshold' => 0.0, 'provider' => '',
            'facecount' => -1, 'faces' => [], 'imagewidth' => 0, 'imageheight' => 0, 'confirmed' => false];
        if (!face_matcher::local_available()) {
            return $out;
        }
        $r = python_runner::compare_live_to_reference('', $binary, (int) round(face_matcher::local_threshold()));
        if (empty($r['ok'])) {
            return $out;
        }
        $out['ok'] = true;
        $out['provider'] = face_matcher::ENGINE_LOCAL;
        $out['facecount'] = (int) $r['facecount'];
        $out['faces'] = $r['faces'];
        $out['imagewidth'] = (int) $r['imagewidth'];
        $out['imageheight'] = (int) $r['imageheight'];
        return $out;
    }
}
