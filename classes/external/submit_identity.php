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

namespace local_moodle_proctor\external;

defined('MOODLE_INTERNAL') || die();

global $CFG;
require_once($CFG->dirroot . '/local/moodle_proctor/lib.php');
require_once($CFG->libdir . '/externallib.php');

use context_course;
use context_system;
use external_api;
use external_function_parameters;
use external_single_structure;
use external_value;
use local_moodle_proctor\enrollment_manager;
use local_moodle_proctor\face_matcher;
use local_moodle_proctor\face_usage_manager;
use local_moodle_proctor\python_runner;
use local_moodle_proctor\profile_rut_manager;
use local_moodle_proctor\rut_helper;
use local_moodle_proctor\storage_manager;

/**
 * Submit identity verification enrollment (ID card + live face).
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class submit_identity extends external_api {
    /**
     * Describes the parameters for submit_identity.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id, 0 for site-wide'),
            'consent' => new external_value(PARAM_BOOL, 'Consent accepted'),
            'idimage' => new external_value(PARAM_RAW, 'Base64 JPEG of Chilean ID card'),
            'faceimage' => new external_value(PARAM_RAW, 'Base64 JPEG of live face reference'),
            'verifydetail' => new external_value(PARAM_RAW, 'JSON verification metadata from browser'),
            'livenessimages' => new external_value(
                PARAM_RAW,
                'JSON object step => base64 JPEG of the face at each liveness step',
                VALUE_DEFAULT,
                ''
            ),
        ]);
    }

    /**
     * Submits the identity verification enrollment (ID card and live face).
     *
     * @param int $courseid
     * @param bool $consent
     * @param string $idimage
     * @param string $faceimage
     * @param string $verifydetail
     * @param string $livenessimages
     * @return array
     */
    public static function execute(
        int $courseid,
        bool $consent,
        string $idimage,
        string $faceimage,
        string $verifydetail,
        string $livenessimages = ''
    ): array {
        global $USER;

        self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'consent' => $consent,
            'idimage' => $idimage,
            'faceimage' => $faceimage,
            'verifydetail' => $verifydetail,
            'livenessimages' => $livenessimages,
        ]);

        $context = $courseid ? context_course::instance($courseid) : context_system::instance();
        self::validate_context($context);
        require_capability('local/moodle_proctor:enroll', $context);

        if (!$consent) {
            throw new \invalid_parameter_exception('Consent required');
        }

        $storage = new storage_manager();
        if (!$storage->is_ready()) {
            throw new \moodle_exception('storage_notready', 'local_moodle_proctor');
        }

        $idbinary = self::decode_image($idimage);
        $facebinary = self::decode_image($faceimage);
        if ($idbinary === null || $facebinary === null) {
            throw new \invalid_parameter_exception('Invalid image data');
        }

        $detail = json_decode($verifydetail, true);
        if (!is_array($detail)) {
            $detail = [];
        }

        $livenessimages = self::decode_liveness_images($livenessimages);
        if (empty($detail['livenesspassed'])) {
            throw new \moodle_exception('identity_livenessfailed', 'local_moodle_proctor');
        }
        // The MediaPipe liveness check always produces its 4 photos; without them it did not run here.
        if (($detail['livenessmode'] ?? '') === 'mediapipe' && count($livenessimages) < count(storage_manager::LIVENESS_STEPS)) {
            throw new \moodle_exception('identity_livenessfailed', 'local_moodle_proctor');
        }

        // Face match decided by the server, never by the score the browser sends.
        if (face_matcher::available()) {
            $match = compare_faces::recall($courseid, $idbinary, $facebinary);
            if ($match === null) {
                $result = face_matcher::compare($idbinary, $facebinary, (object) [
                    'userid' => (int) $USER->id,
                    'courseid' => $courseid,
                    'source' => face_usage_manager::SOURCE_ENROLLMENT,
                ]);
                if (empty($result['ok'])) {
                    throw new \moodle_exception('identity_matchfailed', 'local_moodle_proctor', '', 0);
                }
                $match = $result;
            }
            $matchscore = (float) $match['similarity'];
            $detail['matchscore'] = $matchscore;
            $detail['matchprovider'] = $match['provider'];
            $detail['matchthreshold'] = $match['threshold'];
            $detail['matchverified'] = true;
            if (empty($match['matched'])) {
                throw new \moodle_exception('identity_matchfailed', 'local_moodle_proctor', '', $match['threshold']);
            }

            // The liveness photos must show the same person as the face reference (free local check).
            if (face_matcher::local_available()) {
                foreach (['center', 'front'] as $step) {
                    if (!isset($livenessimages[$step])) {
                        continue;
                    }
                    $same = python_runner::compare_live_to_reference(
                        $facebinary,
                        $livenessimages[$step],
                        (int) round(face_matcher::local_threshold())
                    );
                    if (
                        !empty($same['ok']) && (int) $same['facecount'] === 1
                            && (float) $same['similarity'] < face_matcher::local_threshold()
                    ) {
                        throw new \moodle_exception('identity_livenessfailed', 'local_moodle_proctor');
                    }
                }
            }
        } else {
            // No engine on the server: keep the browser result, flagged as unverified.
            $matchscore = isset($detail['matchscore']) ? (float) $detail['matchscore'] : 0.0;
            $detail['matchverified'] = false;
            $minscore = (float) get_config('local_moodle_proctor', 'facematchthreshold') ?: 36.0;
            if ($matchscore < $minscore) {
                throw new \moodle_exception('identity_matchfailed', 'local_moodle_proctor', '', $minscore);
            }
        }

        $rut = trim((string) ($detail['rut'] ?? ''));
        $fullname = trim((string) ($detail['fullname'] ?? ''));
        if ($fullname === '' || strlen($fullname) < 3) {
            throw new \moodle_exception('identity_nameinvalid', 'local_moodle_proctor');
        }
        if (!rut_helper::validate($rut)) {
            throw new \moodle_exception('identity_rutinvalid', 'local_moodle_proctor');
        }
        $detail['rut'] = rut_helper::format($rut);
        $detail['fullname'] = $fullname;

        $config = local_moodle_proctor_get_config();
        profile_rut_manager::ensure_field();

        $profilerut = profile_rut_manager::get_user_rut((int) $USER->id);

        if (!empty($config->syncrutfromid) && $profilerut === '') {
            if (profile_rut_manager::set_user_rut((int) $USER->id, $detail['rut'])) {
                $profilerut = profile_rut_manager::get_user_rut((int) $USER->id);
                $detail['rutsynced'] = true;
            }
        }

        if (!empty($config->comparerutprofile) && $profilerut !== '') {
            if (!profile_rut_manager::ruts_match($profilerut, $detail['rut'])) {
                throw new \moodle_exception('identity_rutmismatch', 'local_moodle_proctor', '', (object) [
                    'profile' => rut_helper::format_display($profilerut),
                    'scanned' => rut_helper::format_display($detail['rut']),
                ]);
            }
            $detail['rutmatched'] = true;
        }

        if (!empty($config->requirerutprofile)) {
            $profilerut = profile_rut_manager::get_user_rut((int) $USER->id);
            if ($profilerut === '' || !rut_helper::validate($profilerut)) {
                throw new \moodle_exception('identity_rutprofilerequired', 'local_moodle_proctor');
            }
        }

        $detail['profilerut'] = $profilerut;

        $manager = new enrollment_manager();
        $record = $manager->save_identity(
            (int) $USER->id,
            $courseid,
            true,
            $idbinary,
            $facebinary,
            $matchscore,
            $detail,
            $livenessimages
        );

        return [
            'success' => true,
            'status' => (int) $record->status,
            'facematchscore' => $matchscore,
        ];
    }

    /**
     * Decodes a base64 image or data URL into binary data.
     *
     * @param string $image
     * @return string|null
     */
    protected static function decode_image(string $image): ?string {
        $binary = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $image));
        if ($binary === false || strlen($binary) < 100) {
            return null;
        }
        return $binary;
    }

    /**
     * Decode the liveness photos: known steps only, JPEG only, bounded size.
     *
     * @param string $json JSON object step => data URL.
     * @return array step => JPEG binary
     */
    protected static function decode_liveness_images(string $json): array {
        $images = json_decode($json, true);
        if (!is_array($images)) {
            return [];
        }
        $out = [];
        foreach (storage_manager::LIVENESS_STEPS as $step) {
            if (!isset($images[$step]) || !is_string($images[$step])) {
                continue;
            }
            $binary = self::decode_image($images[$step]);
            if ($binary === null || strlen($binary) > 512000 || strncmp($binary, "\xFF\xD8\xFF", 3) !== 0) {
                continue;
            }
            $out[$step] = $binary;
        }
        return $out;
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Success'),
            'status' => new external_value(PARAM_INT, 'Enrollment status'),
            'facematchscore' => new external_value(PARAM_FLOAT, 'Face match score'),
        ]);
    }
}
