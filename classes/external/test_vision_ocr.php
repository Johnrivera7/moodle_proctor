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

use context_system;
use external_api;
use external_function_parameters;
use external_single_structure;
use external_value;
use local_moodle_proctor\id_ocr_runner;
use local_moodle_proctor\ocr_usage_manager;
use local_moodle_proctor\storage_manager;

/**
 * Admin vision test OCR via base64 (camera or file picker).
 */
class test_vision_ocr extends external_api {

    /**
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'image' => new external_value(PARAM_RAW, 'Base64 JPEG/PNG'),
        ]);
    }

    /**
     * @param string $image
     * @return array
     */
    public static function execute(string $image): array {
        self::validate_parameters(self::execute_parameters(), compact('image'));
        $context = context_system::instance();
        self::validate_context($context);
        require_capability('local/moodle_proctor:manage', $context);
        return self::run_test($image);
    }

    /**
     * Run admin vision OCR test (callable from webservice or vision_test.php).
     *
     * @param string $image Base64 data URL or raw base64.
     * @return array
     */
    public static function run_test(string $image): array {
        global $USER;

        @set_time_limit(75);

        $empty = parse_id_card::empty_response();
        $empty['rawtext'] = '';
        $empty['usage'] = self::usage_payload();

        $storage = new storage_manager();
        if (!$storage->is_ready()) {
            $empty['error'] = get_string('storage_notready', 'local_moodle_proctor');
            return $empty;
        }

        $binary = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $image));
        if ($binary === false || strlen($binary) < 100) {
            $empty['error'] = get_string('vision_test_upload_size', 'local_moodle_proctor');
            return $empty;
        }

        $stamp = time() . '_' . random_int(1000, 9999);
        $storage->ensure_directory('ocr_log/tmp/' . (int) $USER->id);
        $relpath = 'ocr_log/tmp/' . (int) $USER->id . '/test_' . $stamp . '.jpg';
        if (!$storage->save_file($relpath, $binary)) {
            $empty['error'] = get_string('storage_writefailed', 'local_moodle_proctor');
            return $empty;
        }

        $logctx = (object) [
            'userid' => (int) $USER->id,
            'courseid' => 0,
            'istest' => 1,
            'source' => ocr_usage_manager::SOURCE_VISION_TEST,
        ];

        $run = id_ocr_runner::parse_file(
            $storage->absolute_path($relpath),
            $storage->get_basepath(),
            false,
            $logctx
        );

        if (!$run['success']) {
            $empty['error'] = $run['error'] ?: get_string('identity_data_read_failed', 'local_moodle_proctor');
            $empty['errorcode'] = (string) ($run['errorcode'] ?? '');
            $empty['logid'] = (int) ($run['logid'] ?? 0);
            $empty['usage'] = self::usage_payload();
            return $empty;
        }

        $data = $run['data'];
        if (!empty($run['engine'])) {
            $data['engine'] = $run['engine'];
        }
        $response = parse_id_card::map_data($data);
        $response['logid'] = (int) ($run['logid'] ?? 0);
        $response['rawtext'] = (string) ($run['rawtext'] ?? '');
        $response['usage'] = self::usage_payload();
        return $response;
    }

    /**
     * @return array
     */
    protected static function usage_payload(): array {
        $summary = ocr_usage_manager::usage_summary();
        return [
            'used' => $summary->used,
            'limit' => $summary->limit,
            'remaining' => $summary->remaining ?? -1,
            'percent' => $summary->percent,
            'monthlabel' => $summary->monthlabel,
        ];
    }

    /**
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'OCR succeeded'),
            'rut' => new external_value(PARAM_TEXT, 'Normalized RUT'),
            'rutdisplay' => new external_value(PARAM_TEXT, 'Formatted RUT'),
            'rutvalid' => new external_value(PARAM_BOOL, 'RUT check digit valid'),
            'fullname' => new external_value(PARAM_TEXT, 'Surnames + names'),
            'apellidos' => new external_value(PARAM_TEXT, 'Surnames'),
            'nombres' => new external_value(PARAM_TEXT, 'Given names'),
            'birthdate' => new external_value(PARAM_TEXT, 'Birth date'),
            'nacionalidad' => new external_value(PARAM_TEXT, 'Nationality'),
            'sexo' => new external_value(PARAM_TEXT, 'Sex'),
            'numdoc' => new external_value(PARAM_TEXT, 'Document number'),
            'fechaemision' => new external_value(PARAM_TEXT, 'Issue date'),
            'fechavenc' => new external_value(PARAM_TEXT, 'Expiry date'),
            'engine' => new external_value(PARAM_TEXT, 'OCR engine'),
            'error' => new external_value(PARAM_TEXT, 'Error detail'),
            'errorcode' => new external_value(PARAM_ALPHANUMEXT, 'Error code'),
            'debugpath' => new external_value(PARAM_TEXT, 'Debug path'),
            'logid' => new external_value(PARAM_INT, 'Log id'),
            'expired' => new external_value(PARAM_BOOL, 'ID expiry date is in the past'),
            'rawtext' => new external_value(PARAM_RAW, 'Raw OCR text'),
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
