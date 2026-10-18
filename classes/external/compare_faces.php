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
use local_moodle_proctor\aws_rekognition;
use local_moodle_proctor\face_matcher;
use local_moodle_proctor\face_usage_manager;
use local_moodle_proctor\storage_manager;

/**
 * Server-side facial comparison (ID card face vs. live selfie) via Amazon Rekognition.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class compare_faces extends external_api {
    /**
     * Describes the parameters for compare_faces.
     *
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
     * Compares the ID card face with the live selfie using Amazon Rekognition.
     *
     * @param int $courseid
     * @param string $idimage
     * @param string $faceimage
     * @return array
     */
    public static function execute(int $courseid, string $idimage, string $faceimage): array {
        global $USER;

        @set_time_limit(60);

        self::validate_parameters(self::execute_parameters(), compact('courseid', 'idimage', 'faceimage'));

        $context = $courseid ? context_course::instance($courseid) : context_system::instance();
        self::validate_context($context);
        require_capability('local/moodle_proctor:enroll', $context);

        $out = [
            'success' => false,
            'matched' => false,
            'similarity' => 0.0,
            'provider' => '',
            'threshold' => 0.0,
            'error' => '',
        ];

        if (!face_matcher::available()) {
            $out['error'] = get_string('rekognition_not_configured', 'local_moodle_proctor');
            return $out;
        }

        $source = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $idimage));
        $target = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $faceimage));
        if ($source === false || $target === false || strlen($source) < 100 || strlen($target) < 100) {
            $out['error'] = get_string('rekognition_bad_image', 'local_moodle_proctor');
            return $out;
        }

        $result = face_matcher::compare($source, $target, (object) [
            'userid' => (int) $USER->id,
            'courseid' => $courseid,
            'source' => face_usage_manager::SOURCE_ENROLLMENT,
        ]);
        if (empty($result['ok'])) {
            $out['error'] = get_string('rekognition_bad_response', 'local_moodle_proctor');
            return $out;
        }
        self::remember($courseid, $source, $target, $result);

        $out['success'] = true;
        $out['matched'] = !empty($result['matched']);
        $out['similarity'] = (float) $result['similarity'];
        $out['provider'] = (string) $result['provider'];
        $out['threshold'] = (float) $result['threshold'];
        if ($result['facecount'] === 0) {
            $out['error'] = get_string('rekognition_no_face', 'local_moodle_proctor');
        }
        return $out;
    }

    /**
     * Keep the server's own result for this exact pair of images, so submit_identity can use it
     * instead of the score the browser sends (and without paying for a second comparison).
     *
     * @param int $courseid
     * @param string $source
     * @param string $target
     * @param array $result face_matcher result.
     */
    protected static function remember(int $courseid, string $source, string $target, array $result): void {
        global $SESSION;
        $SESSION->local_moodle_proctor_facematch = [
            'key' => self::pair_key($courseid, $source, $target),
            'matched' => !empty($result['matched']),
            'similarity' => (float) $result['similarity'],
            'threshold' => (float) $result['threshold'],
            'provider' => (string) $result['provider'],
            'time' => time(),
        ];
    }

    /**
     * Server result previously computed for this pair, if any (valid 30 minutes).
     *
     * @param int $courseid
     * @param string $source
     * @param string $target
     * @return array|null
     */
    public static function recall(int $courseid, string $source, string $target): ?array {
        global $SESSION;
        $cached = $SESSION->local_moodle_proctor_facematch ?? null;
        if (
            !is_array($cached) || ($cached['key'] ?? '') !== self::pair_key($courseid, $source, $target)
                || (int) ($cached['time'] ?? 0) < time() - 1800
        ) {
            return null;
        }
        return $cached;
    }

    /**
     * Builds the cache key for a course and image pair.
     *
     * @param int $courseid
     * @param string $source
     * @param string $target
     * @return string
     */
    protected static function pair_key(int $courseid, string $source, string $target): string {
        return $courseid . ':' . sha1($source) . ':' . sha1($target);
    }

    /**
     * Checks whether a Rekognition error means no face was detected.
     *
     * @param string $error
     * @return bool
     */
    public static function is_no_face_error(string $error): bool {
        return stripos($error, 'no face') !== false
            || stripos($error, 'InvalidParameterException') !== false
            || stripos($error, 'detected in the') !== false;
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Comparison ran successfully'),
            'matched' => new external_value(PARAM_BOOL, 'Similarity >= threshold'),
            'similarity' => new external_value(PARAM_FLOAT, 'Best similarity 0-100'),
            'provider' => new external_value(PARAM_ALPHA, 'Facial engine used'),
            'threshold' => new external_value(PARAM_FLOAT, 'Threshold of that engine', VALUE_OPTIONAL),
            'error' => new external_value(PARAM_TEXT, 'Error detail'),
        ]);
    }
}
