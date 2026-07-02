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
use local_moodle_proctor\aws_rekognition;

/**
 * Server-side facial comparison (ID card face vs. live selfie) via Amazon Rekognition.
 */
class compare_faces extends external_api {

    /**
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_DEFAULT, 0),
            'idimage' => new external_value(PARAM_RAW, 'Base64 JPEG of the ID card (source face)'),
            'faceimage' => new external_value(PARAM_RAW, 'Base64 JPEG of the live selfie (target)'),
        ]);
    }

    /**
     * @param int $courseid
     * @param string $idimage
     * @param string $faceimage
     * @return array
     */
    public static function execute(int $courseid, string $idimage, string $faceimage): array {
        @set_time_limit(60);

        self::validate_parameters(self::execute_parameters(), compact('courseid', 'idimage', 'faceimage'));

        $context = $courseid ? context_course::instance($courseid) : context_system::instance();
        self::validate_context($context);
        require_capability('local/moodle_proctor:enroll', $context);

        $out = [
            'success' => false,
            'matched' => false,
            'similarity' => 0.0,
            'provider' => 'rekognition',
            'error' => '',
        ];

        if (!aws_rekognition::is_configured()) {
            $out['error'] = get_string('rekognition_not_configured', 'local_moodle_proctor');
            return $out;
        }

        $source = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $idimage));
        $target = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $faceimage));
        if ($source === false || $target === false) {
            $out['error'] = get_string('rekognition_bad_image', 'local_moodle_proctor');
            return $out;
        }

        $result = aws_rekognition::compare_faces($source, $target);
        if (!$result['ok']) {
            // Treat "no face" as a valid (non-matching) outcome, not a hard error.
            if (stripos($result['error'], 'no face') !== false
                || stripos($result['error'], 'InvalidParameterException') !== false
                || stripos($result['error'], 'detected in the') !== false) {
                $out['success'] = true;
                $out['matched'] = false;
                $out['similarity'] = 0.0;
                $out['error'] = get_string('rekognition_no_face', 'local_moodle_proctor');
                return $out;
            }
            $out['error'] = $result['error'];
            return $out;
        }

        $out['success'] = true;
        $out['matched'] = (bool) $result['matched'];
        $out['similarity'] = (float) $result['similarity'];
        return $out;
    }

    /**
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Comparison ran successfully'),
            'matched' => new external_value(PARAM_BOOL, 'Similarity >= threshold'),
            'similarity' => new external_value(PARAM_FLOAT, 'Best similarity 0-100'),
            'provider' => new external_value(PARAM_ALPHA, 'Facial engine used'),
            'error' => new external_value(PARAM_TEXT, 'Error detail'),
        ]);
    }
}
