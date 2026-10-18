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

use context_module;
use external_api;
use external_function_parameters;
use external_single_structure;
use external_value;
use local_moodle_proctor\aws_rekognition;
use local_moodle_proctor\enrollment_manager;
use local_moodle_proctor\face_usage_manager;
use local_moodle_proctor\incident_logger;
use local_moodle_proctor\python_runner;
use local_moodle_proctor\session_manager;
use local_moodle_proctor\storage_manager;

/**
 * On entering a proctored quiz, compare the live face with the enrolled ID photo.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class verify_quiz_identity extends external_api {
    /**
     * Describes the parameters for verify_quiz_identity.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'image' => new external_value(PARAM_RAW, 'Base64 JPEG of the live face at entry'),
        ]);
    }

    /**
     * Compares the live face with the enrolled ID photo when entering a quiz.
     *
     * @param int $attemptid
     * @param int $cmid
     * @param string $image
     * @return array
     */
    public static function execute(int $attemptid, int $cmid, string $image): array {
        global $DB, $USER;

        @set_time_limit(60);
        self::validate_parameters(self::execute_parameters(), compact('attemptid', 'cmid', 'image'));

        $context = context_module::instance($cmid);
        self::validate_context($context);
        require_capability('mod/quiz:attempt', $context);

        $out = [
            'enabled' => false,
            'checked' => false,
            'matched' => false,
            'similarity' => 0.0,
            'threshold' => 0.0,
            'message' => '',
        ];

        $config = local_moodle_proctor_get_config();
        if (empty($config->requirequizidentity)) {
            return $out;
        }
        $userekognition = aws_rekognition::is_configured()
            && (($config->facematchprovider ?? 'local') === 'rekognition');
        $out['enabled'] = true;

        if ($userekognition && face_usage_manager::assert_can_use() !== '') {
            // Do not block the student if the monthly quota is exhausted.
            $out['message'] = get_string('rekognition_quiz_skipped', 'local_moodle_proctor');
            return $out;
        }
        if (!$userekognition && !python_runner::venv_is_ready()) {
            $out['message'] = get_string('identity_local_unavailable', 'local_moodle_proctor');
            return $out;
        }

        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid, 'userid' => $USER->id], '*', MUST_EXIST);
        $quiz = $DB->get_record('quiz', ['id' => $attempt->quiz], '*', MUST_EXIST);
        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);

        $storage = new storage_manager();
        if (!$storage->is_ready()) {
            return $out;
        }

        // Reference: enrolled ID card face (fallback to reference selfie).
        $enrollment = new enrollment_manager();
        $enroll = $enrollment->get((int) $USER->id, (int) $cm->course);
        if (!$enroll) {
            $enroll = $enrollment->get((int) $USER->id, 0);
        }
        $refrel = '';
        if ($enroll) {
            $refrel = !empty($enroll->idphotopath) ? $enroll->idphotopath : (string) ($enroll->photopath ?? '');
        }
        if ($refrel === '') {
            $out['message'] = get_string('rekognition_quiz_noref', 'local_moodle_proctor');
            return $out;
        }
        $refbinary = $storage->read_file($refrel);
        if ($refbinary === null) {
            $out['message'] = get_string('rekognition_quiz_noref', 'local_moodle_proctor');
            return $out;
        }

        $target = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $image));
        if ($target === false || strlen($target) < 100) {
            return $out;
        }

        $threshold = $userekognition
            ? aws_rekognition::similarity_threshold()
            : (float) ($config->facematchthreshold ?? 55);
        $out['threshold'] = $threshold;

        $session = (new session_manager())->start(
            (int) $USER->id,
            (int) $cm->course,
            (int) $quiz->id,
            $attemptid
        );

        if ($userekognition) {
            $result = aws_rekognition::compare_faces($refbinary, $target, $threshold);
            $logctx = (object) [
                'userid' => (int) $USER->id,
                'courseid' => (int) $cm->course,
                'quizid' => (int) $quiz->id,
                'attemptid' => $attemptid,
                'sessionid' => (int) $session->id,
                'source' => face_usage_manager::SOURCE_QUIZ,
                'provider' => 'rekognition',
                'threshold' => $threshold,
            ];
            face_usage_manager::record($result, $logctx, $storage, $refbinary, $target);
            $noface = !$result['ok'] && compare_faces::is_no_face_error($result['error']);
            $matched = !empty($result['ok']) && !empty($result['matched']);
            $out['similarity'] = (float) ($result['similarity'] ?? 0);
        } else {
            $local = python_runner::compare_live_to_reference($refbinary, $target, (int) $threshold);
            $result = ['ok' => $local['ok']];
            $noface = !$local['ok'] || $local['reason'] === 'no_face';
            $matched = !empty($local['matched']);
            $out['similarity'] = (float) $local['similarity'];
        }

        $out['checked'] = !empty($result['ok']) || $noface;
        $out['matched'] = $matched;

        if (!$matched) {
            $incidents = new incident_logger();
            if ($noface || !$result['ok']) {
                $incidents->log(
                    (int) $session->id,
                    'identity_noface',
                    incident_logger::SEVERITY_WARNING,
                    get_string('rekognition_quiz_noface', 'local_moodle_proctor')
                );
                $out['message'] = get_string('rekognition_quiz_noface', 'local_moodle_proctor');
            } else {
                $incidents->log(
                    (int) $session->id,
                    'identity_mismatch',
                    incident_logger::SEVERITY_CRITICAL,
                    get_string('rekognition_quiz_mismatch_detail', 'local_moodle_proctor', (object) [
                        'similarity' => $out['similarity'],
                        'threshold' => $threshold,
                    ])
                );
                $out['message'] = get_string('rekognition_quiz_mismatch', 'local_moodle_proctor');
            }
        } else {
            $out['message'] = get_string('rekognition_quiz_ok', 'local_moodle_proctor', (object) [
                'similarity' => $out['similarity'],
            ]);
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
            'enabled' => new external_value(PARAM_BOOL, 'Identity check active'),
            'checked' => new external_value(PARAM_BOOL, 'Comparison performed'),
            'matched' => new external_value(PARAM_BOOL, 'Face matched'),
            'similarity' => new external_value(PARAM_FLOAT, 'Similarity 0-100'),
            'threshold' => new external_value(PARAM_FLOAT, 'Threshold used'),
            'message' => new external_value(PARAM_TEXT, 'User-facing message'),
        ]);
    }
}
