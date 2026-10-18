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
use local_moodle_proctor\id_ocr_runner;
use local_moodle_proctor\storage_manager;

/**
 * Server-side OCR of a Chilean ID card still capture (enrollment).
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class parse_id_card extends external_api {
    /**
     * Describes the parameters for parse_id_card.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_DEFAULT, 0),
            'image' => new external_value(PARAM_RAW, 'Base64 JPEG of the cropped ID card'),
        ]);
    }

    /**
     * Runs server-side OCR on a captured Chilean ID card image.
     *
     * @param int $courseid
     * @param string $image
     * @return array
     */
    public static function execute(int $courseid, string $image): array {
        global $USER;

        @set_time_limit(75);
        @ignore_user_abort(true);

        self::validate_parameters(self::execute_parameters(), compact('courseid', 'image'));

        $context = $courseid ? context_course::instance($courseid) : context_system::instance();
        self::validate_context($context);
        require_capability('local/moodle_proctor:enroll', $context);

        $empty = self::empty_response();

        $storage = new storage_manager();
        if (!$storage->is_ready()) {
            $empty['error'] = get_string('storage_notready', 'local_moodle_proctor');
            return $empty;
        }

        $binary = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $image));
        if ($binary === false || strlen($binary) < 100) {
            throw new \invalid_parameter_exception('Invalid image data');
        }

        $config = local_moodle_proctor_get_config();
        $debug = !empty($config->idocrdebug);
        $stamp = time() . '_' . random_int(1000, 9999);

        if ($debug) {
            $basedir = 'idocr_debug/' . (int) $USER->id . '/capture_' . $stamp;
            $storage->ensure_directory($basedir);
            $relpath = $basedir . '/capture.jpg';
        } else {
            $storage->ensure_directory('idocr_tmp/' . (int) $USER->id);
            $relpath = 'idocr_tmp/' . (int) $USER->id . '/card_' . $stamp . '.jpg';
        }

        if (!$storage->save_file($relpath, $binary)) {
            $empty['error'] = get_string('storage_writefailed', 'local_moodle_proctor');
            return $empty;
        }

        $abspath = $storage->absolute_path($relpath);
        $logctx = (object) [
            'userid' => (int) $USER->id,
            'courseid' => $courseid,
            'istest' => 0,
            'source' => \local_moodle_proctor\ocr_usage_manager::SOURCE_ENROLLMENT,
        ];
        try {
            $run = id_ocr_runner::parse_file($abspath, $storage->get_basepath(), $debug, $logctx);
        } catch (\Throwable $e) {
            debugging('ID OCR exception: ' . $e->getMessage(), DEBUG_DEVELOPER);
            if (!$debug) {
                $storage->delete_file($relpath);
            }
            $empty['error'] = get_string('identity_data_read_failed', 'local_moodle_proctor');
            return $empty;
        }

        if ($debug) {
            $logpath = $basedir . '/ocr.log';
            $log = 'image: ' . $relpath . "\n";
            $log .= 'engine: ' . ($run['engine'] ?? '') . "\n";
            $log .= 'success: ' . ($run['success'] ? 'yes' : 'no') . "\n";
            $log .= 'error: ' . ($run['error'] ?? '') . "\n";
            $log .= ($run['log'] ?? '') . "\n";
            $storage->save_file($logpath, $log);
            if ($run['success']) {
                $storage->save_file(
                    $basedir . '/result.json',
                    json_encode($run['data'], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
                );
            }
        } else {
            $storage->delete_file($relpath);
        }

        if (!$run['success']) {
            debugging('ID OCR failed: ' . ($run['error'] ?? 'unknown'), DEBUG_DEVELOPER);
            $empty['error'] = $run['error'] ?: get_string('identity_data_read_failed', 'local_moodle_proctor');
            $empty['errorcode'] = (string) ($run['errorcode'] ?? '');
            if ($debug) {
                $empty['debugpath'] = $basedir;
            }
            return $empty;
        }

        $data = $run['data'];
        if (!empty($run['engine']) && empty($data['engine'])) {
            $data['engine'] = $run['engine'];
        }
        $response = self::map_data($data);
        if ($debug) {
            $response['debugpath'] = $basedir;
        }
        $response['logid'] = (int) ($run['logid'] ?? 0);
        return $response;
    }

    /**
     * Returns the default (unsuccessful) response structure.
     *
     * @return array
     */
    public static function empty_response(): array {
        return [
            'success' => false,
            'rut' => '',
            'rutdisplay' => '',
            'rutvalid' => false,
            'fullname' => '',
            'apellidos' => '',
            'nombres' => '',
            'birthdate' => '',
            'nacionalidad' => '',
            'sexo' => '',
            'numdoc' => '',
            'fechaemision' => '',
            'fechavenc' => '',
            'engine' => '',
            'error' => '',
            'errorcode' => '',
            'debugpath' => '',
            'logid' => 0,
            'expired' => false,
        ];
    }

    /**
     * Maps parsed ID card data to the webservice response structure.
     *
     * @param array $data
     * @return array
     */
    public static function map_data(array $data): array {
        $venents = (int) ($data['fechavenc_ts'] ?? 0);
        return [
            'success' => true,
            'rut' => (string) ($data['rut'] ?? ''),
            'rutdisplay' => (string) ($data['rutdisplay'] ?? ''),
            'rutvalid' => !empty($data['rutvalid']),
            'fullname' => (string) ($data['fullname'] ?? ''),
            'apellidos' => (string) ($data['apellidos'] ?? ''),
            'nombres' => (string) ($data['nombres'] ?? ''),
            'birthdate' => (string) ($data['birthdate'] ?? ''),
            'nacionalidad' => (string) ($data['nacionalidad'] ?? ''),
            'sexo' => (string) ($data['sexo'] ?? ''),
            'numdoc' => (string) ($data['numdoc'] ?? ''),
            'fechaemision' => (string) ($data['fechaemision'] ?? ''),
            'fechavenc' => (string) ($data['fechavenc'] ?? ''),
            'engine' => (string) ($data['engine'] ?? 'server'),
            'error' => '',
            'errorcode' => '',
            'debugpath' => '',
            'logid' => 0,
            'expired' => $venents > 0 && $venents < time(),
        ];
    }

    /**
     * Returns description of method result value.
     *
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
            'errorcode' => new external_value(PARAM_ALPHANUMEXT, 'Machine-readable error code'),
            'debugpath' => new external_value(PARAM_TEXT, 'Relative debug folder when debug enabled'),
            'logid' => new external_value(PARAM_INT, 'OCR log record id'),
            'expired' => new external_value(PARAM_BOOL, 'ID expiry date is in the past'),
        ]);
    }
}
