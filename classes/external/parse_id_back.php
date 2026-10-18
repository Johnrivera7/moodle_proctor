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
use local_moodle_proctor\google_vision_ocr;
use local_moodle_proctor\id_card_back_parser;
use local_moodle_proctor\ocr_usage_manager;
use local_moodle_proctor\storage_manager;

/**
 * Server-side OCR of the back of a Chilean ID card (birthplace, profession, MRZ).
 *
 * Called in the background after the QR is read, with the same frame. Uses Google Vision
 * only (no slow local fallback) and never stores the image.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class parse_id_back extends external_api {
    /**
     * Describes the parameters for parse_id_back.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'courseid' => new external_value(PARAM_INT, 'Course id', VALUE_DEFAULT, 0),
            'image' => new external_value(PARAM_RAW, 'Base64 JPEG of the back of the ID card'),
        ]);
    }

    /**
     * Runs OCR on the back of a Chilean ID card.
     *
     * @param int $courseid
     * @param string $image
     * @return array
     */
    public static function execute(int $courseid, string $image): array {
        global $USER;

        @set_time_limit(45);
        self::validate_parameters(self::execute_parameters(), compact('courseid', 'image'));

        $context = $courseid ? context_course::instance($courseid) : context_system::instance();
        self::validate_context($context);
        require_capability('local/moodle_proctor:enroll', $context);

        $out = self::empty_response();
        if (!google_vision_ocr::is_configured()) {
            $out['error'] = get_string('googlevision_not_configured', 'local_moodle_proctor');
            return $out;
        }
        $limiterr = ocr_usage_manager::assert_can_use();
        if ($limiterr !== '') {
            $out['error'] = $limiterr;
            return $out;
        }

        $binary = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $image));
        if ($binary === false || strlen($binary) < 100 || strlen($binary) > 4 * 1024 * 1024) {
            throw new \invalid_parameter_exception('Invalid image data');
        }

        $vision = google_vision_ocr::parse_image_binary($binary, true);
        $back = $vision['success'] ? id_card_back_parser::parse_text((string) $vision['rawtext']) : null;

        // Count the call against the monthly Vision quota, like the front.
        $logged = $vision;
        $logged['data'] = $back
            ? ['fullname' => trim(($back['mrz']['nombres'] ?? '') . ' ' . ($back['mrz']['apellidos'] ?? ''))]
            : [];
        ocr_usage_manager::record_vision_call($logged, (object) [
            'userid' => (int) $USER->id,
            'courseid' => $courseid,
            'istest' => 0,
            'source' => ocr_usage_manager::SOURCE_ENROLLMENT,
        ], new storage_manager());

        if (!$back) {
            $out['error'] = (string) ($vision['error'] ?? '') ?: get_string('identity_data_read_failed', 'local_moodle_proctor');
            return $out;
        }

        $mrz = $back['mrz'];
        return [
            'success' => true,
            'lugarnacimiento' => $back['lugarnacimiento'],
            'profesion' => $back['profesion'],
            'mrzvalid' => !empty($mrz['numdoc']) || !empty($mrz['birthdate']),
            'mrznumdoc' => (string) ($mrz['numdoc'] ?? ''),
            'mrzrun' => (string) ($mrz['run'] ?? ''),
            'mrzbirthdate' => (string) ($mrz['birthdate'] ?? ''),
            'mrzfechavenc' => (string) ($mrz['fechavenc'] ?? ''),
            'mrzsexo' => (string) ($mrz['sexo'] ?? ''),
            'mrznacionalidad' => (string) ($mrz['nacionalidad'] ?? ''),
            'mrzapellidos' => (string) ($mrz['apellidos'] ?? ''),
            'mrznombres' => (string) ($mrz['nombres'] ?? ''),
            'error' => '',
        ];
    }

    /**
     * Returns the default (unsuccessful) response structure.
     *
     * @return array
     */
    public static function empty_response(): array {
        return [
            'success' => false,
            'lugarnacimiento' => '',
            'profesion' => '',
            'mrzvalid' => false,
            'mrznumdoc' => '',
            'mrzrun' => '',
            'mrzbirthdate' => '',
            'mrzfechavenc' => '',
            'mrzsexo' => '',
            'mrznacionalidad' => '',
            'mrzapellidos' => '',
            'mrznombres' => '',
            'error' => '',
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
            'lugarnacimiento' => new external_value(PARAM_TEXT, 'Birthplace ("Nació en")'),
            'profesion' => new external_value(PARAM_TEXT, 'Profession, when printed'),
            'mrzvalid' => new external_value(PARAM_BOOL, 'At least one MRZ field passed its check digit'),
            'mrznumdoc' => new external_value(PARAM_TEXT, 'MRZ document number'),
            'mrzrun' => new external_value(PARAM_TEXT, 'MRZ RUN'),
            'mrzbirthdate' => new external_value(PARAM_TEXT, 'MRZ birth date DD-MM-YYYY'),
            'mrzfechavenc' => new external_value(PARAM_TEXT, 'MRZ expiry date DD-MM-YYYY'),
            'mrzsexo' => new external_value(PARAM_TEXT, 'MRZ sex'),
            'mrznacionalidad' => new external_value(PARAM_TEXT, 'MRZ nationality code'),
            'mrzapellidos' => new external_value(PARAM_TEXT, 'MRZ surnames'),
            'mrznombres' => new external_value(PARAM_TEXT, 'MRZ given names'),
            'error' => new external_value(PARAM_TEXT, 'Error detail'),
        ]);
    }
}
