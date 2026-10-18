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

use context_system;
use external_api;
use external_function_parameters;
use external_single_structure;
use external_value;
use local_moodle_proctor\aws_rekognition;
use local_moodle_proctor\face_usage_manager;
use local_moodle_proctor\storage_manager;

/**
 * Admin test: compare two captured images (ID card face vs live face) via Rekognition.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class test_compare_faces extends external_api {
    /**
     * Describes the parameters for test_compare_faces.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'idimage' => new external_value(PARAM_RAW, 'Base64 JPEG of the ID card / source face'),
            'faceimage' => new external_value(PARAM_RAW, 'Base64 JPEG of the live / target face'),
        ]);
    }

    /**
     * Compares two captured images as an admin test.
     *
     * @param string $idimage
     * @param string $faceimage
     * @return array
     */
    public static function execute(string $idimage, string $faceimage): array {
        global $USER;

        @set_time_limit(60);
        self::validate_parameters(self::execute_parameters(), compact('idimage', 'faceimage'));

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('local/moodle_proctor:manage', $context);

        $out = [
            'success' => false,
            'matched' => false,
            'similarity' => 0.0,
            'threshold' => aws_rekognition::similarity_threshold(),
            'provider' => 'rekognition',
            'logid' => 0,
            'error' => '',
            'usage' => self::usage_payload(),
        ];

        if (!aws_rekognition::has_credentials()) {
            $out['error'] = get_string('rekognition_not_configured', 'local_moodle_proctor');
            return $out;
        }

        $source = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $idimage));
        $target = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $faceimage));
        if ($source === false || $target === false || strlen($source) < 100 || strlen($target) < 100) {
            $out['error'] = get_string('rekognition_bad_image', 'local_moodle_proctor');
            return $out;
        }

        $threshold = aws_rekognition::similarity_threshold();
        $result = aws_rekognition::compare_faces($source, $target, $threshold);

        $storage = new storage_manager();
        $logctx = (object) [
            'userid' => (int) $USER->id,
            'courseid' => 0,
            'source' => face_usage_manager::SOURCE_FACETEST,
            'provider' => 'rekognition',
            'threshold' => $threshold,
            'istest' => 1,
        ];
        $out['logid'] = face_usage_manager::record(
            $result,
            $logctx,
            $storage->is_ready() ? $storage : null,
            $source,
            $target
        );
        $out['usage'] = self::usage_payload();

        if (!$result['ok']) {
            if (compare_faces::is_no_face_error($result['error'])) {
                $out['success'] = true;
                $out['matched'] = false;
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
     * Returns the current Rekognition usage summary.
     *
     * @return array
     */
    protected static function usage_payload(): array {
        $summary = face_usage_manager::usage_summary();
        return [
            'used' => $summary->used,
            'limit' => $summary->limit,
            'remaining' => $summary->remaining ?? -1,
            'percent' => $summary->percent,
            'monthlabel' => $summary->monthlabel,
        ];
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Comparison ran'),
            'matched' => new external_value(PARAM_BOOL, 'Similarity >= threshold'),
            'similarity' => new external_value(PARAM_FLOAT, 'Best similarity 0-100'),
            'threshold' => new external_value(PARAM_FLOAT, 'Threshold used'),
            'provider' => new external_value(PARAM_ALPHA, 'Engine used'),
            'logid' => new external_value(PARAM_INT, 'Facematch log id'),
            'error' => new external_value(PARAM_TEXT, 'Error detail'),
            'usage' => new external_single_structure([
                'used' => new external_value(PARAM_INT, 'Used this month'),
                'limit' => new external_value(PARAM_INT, 'Monthly limit'),
                'remaining' => new external_value(PARAM_INT, 'Remaining'),
                'percent' => new external_value(PARAM_FLOAT, 'Percent used'),
                'monthlabel' => new external_value(PARAM_TEXT, 'Month label'),
            ]),
        ]);
    }
}
