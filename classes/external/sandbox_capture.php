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
use local_moodle_proctor\analysis_processor;
use local_moodle_proctor\enrollment_manager;
use local_moodle_proctor\python_runner;
use local_moodle_proctor\storage_manager;

/**
 * Admin sandbox: analyze a webcam capture without a real quiz attempt.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class sandbox_capture extends external_api {
    /** Fake snapshot ids for sandbox jobs (avoid collision with real snapshots). */
    public const SANDBOX_ID_BASE = 880000000;

    /**
     * Describes the parameters for sandbox_capture.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'image' => new external_value(PARAM_RAW, 'Base64 JPEG image'),
            'courseid' => new external_value(PARAM_INT, 'Course id for enrollment reference', VALUE_DEFAULT, 0),
        ]);
    }

    /**
     * Analyzes an admin sandbox webcam capture without a quiz attempt.
     *
     * @param string $image
     * @param int $courseid
     * @return array
     */
    public static function execute(string $image, int $courseid = 0): array {
        global $USER;

        self::validate_parameters(self::execute_parameters(), compact('image', 'courseid'));

        $context = context_system::instance();
        self::validate_context($context);
        require_capability('local/moodle_proctor:manage', $context);

        $storage = new storage_manager();
        if (!$storage->is_ready()) {
            throw new \moodle_exception('storage_notready', 'local_moodle_proctor');
        }

        $binary = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $image));
        if ($binary === false || strlen($binary) < 100) {
            throw new \invalid_parameter_exception('Invalid image data');
        }

        $config = local_moodle_proctor_get_config();
        if (empty($config->enablefaceanalysis) || empty($config->embeddedpython)) {
            return array_merge([
                'success' => true,
                'analysisskipped' => true,
                'message' => get_string('sandbox_analysis_disabled', 'local_moodle_proctor'),
            ], analysis_processor::empty_alert_response());
        }

        $fakeid = self::SANDBOX_ID_BASE + ((int) $USER->id % 100000) + (time() % 10000);
        $relpath = 'sandbox/' . (int) $USER->id . '/capture_' . time() . '.jpg';
        if (!$storage->save_file($relpath, $binary)) {
            throw new \moodle_exception('storage_writefailed', 'local_moodle_proctor');
        }

        $referencepath = null;
        if ($courseid > 0) {
            $enroll = (new enrollment_manager())->get((int) $USER->id, $courseid);
            if ($enroll && !empty($enroll->photopath)) {
                $referencepath = $enroll->photopath;
            }
        }

        $jobrelpath = $storage->queue_analysis_job($fakeid, $relpath, $referencepath);
        if (!$jobrelpath) {
            throw new \moodle_exception('storage_writefailed', 'local_moodle_proctor');
        }

        $jobpath = $storage->absolute_path($jobrelpath);
        $run = python_runner::run_job($jobpath, $storage->get_basepath());
        if (!$run['success']) {
            $detail = trim($run['stderr'] ?? '');
            if ($detail === '' && !empty($run['stdout'])) {
                $detail = trim($run['stdout']);
            }
            return array_merge([
                'success' => false,
                'analysisskipped' => false,
                'message' => get_string('sandbox_analysis_failed', 'local_moodle_proctor'),
                'errordetail' => $detail,
            ], analysis_processor::empty_alert_response());
        }

        $resultpath = $storage->absolute_path('analysis_results/result_' . $fakeid . '.json');
        if (!is_file($resultpath)) {
            return array_merge([
                'success' => false,
                'analysisskipped' => false,
                'message' => get_string('sandbox_analysis_failed', 'local_moodle_proctor'),
                'errordetail' => get_string('sandbox_analysis_no_result', 'local_moodle_proctor'),
            ], analysis_processor::empty_alert_response());
        }

        $data = json_decode(file_get_contents($resultpath), true);
        if (!is_array($data)) {
            return array_merge([
                'success' => false,
                'analysisskipped' => false,
                'message' => get_string('sandbox_analysis_failed', 'local_moodle_proctor'),
                'errordetail' => get_string('sandbox_analysis_bad_json', 'local_moodle_proctor'),
            ], analysis_processor::empty_alert_response());
        }

        $alert = analysis_processor::build_live_alert_from_result($data);
        if (empty($alert['livealert'])) {
            $alert['alertmessage'] = get_string('sandbox_no_alert', 'local_moodle_proctor', (object) [
                'count' => (int) ($data['face_count'] ?? 0),
            ]);
        }

        return array_merge([
            'success' => true,
            'analysisskipped' => false,
            'message' => '',
        ], $alert);
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(array_merge([
            'success' => new external_value(PARAM_BOOL, 'Success'),
            'analysisskipped' => new external_value(PARAM_BOOL, 'Analysis was skipped'),
            'message' => new external_value(PARAM_TEXT, 'Status message'),
            'errordetail' => new external_value(PARAM_TEXT, 'Diagnostic detail for admins', VALUE_DEFAULT, ''),
        ], upload_snapshot::alert_return_structure()));
    }
}
