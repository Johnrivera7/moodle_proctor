<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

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
use local_moodle_proctor\profile_rut_manager;
use local_moodle_proctor\rut_helper;
use local_moodle_proctor\storage_manager;

/**
 * Submit identity verification enrollment (ID card + live face).
 */
class submit_identity extends external_api {

    /**
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id, 0 for site-wide'),
            'consent' => new external_value(PARAM_BOOL, 'Consent accepted'),
            'idimage' => new external_value(PARAM_RAW, 'Base64 JPEG of Chilean ID card'),
            'faceimage' => new external_value(PARAM_RAW, 'Base64 JPEG of live face reference'),
            'verifydetail' => new external_value(PARAM_RAW, 'JSON verification metadata from browser'),
        ]);
    }

    /**
     * @param int $courseid
     * @param bool $consent
     * @param string $idimage
     * @param string $faceimage
     * @param string $verifydetail
     * @return array
     */
    public static function execute(
        int $courseid,
        bool $consent,
        string $idimage,
        string $faceimage,
        string $verifydetail
    ): array {
        global $USER;

        self::validate_parameters(self::execute_parameters(), [
            'courseid' => $courseid,
            'consent' => $consent,
            'idimage' => $idimage,
            'faceimage' => $faceimage,
            'verifydetail' => $verifydetail,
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

        $matchscore = isset($detail['matchscore']) ? (float) $detail['matchscore'] : 0.0;
        $livenessok = !empty($detail['livenesspassed']);
        $provider = $detail['matchprovider'] ?? 'local';
        if ($provider === 'rekognition') {
            $minscore = (float) get_config('local_moodle_proctor', 'rekognitionthreshold') ?: 80.0;
        } else {
            $minscore = (float) get_config('local_moodle_proctor', 'facematchthreshold') ?: 55.0;
        }

        if (!$livenessok) {
            throw new \moodle_exception('identity_livenessfailed', 'local_moodle_proctor');
        }
        if ($matchscore < $minscore) {
            throw new \moodle_exception('identity_matchfailed', 'local_moodle_proctor', '', $minscore);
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
            $detail
        );

        return [
            'success' => true,
            'status' => (int) $record->status,
            'facematchscore' => $matchscore,
        ];
    }

    /**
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
