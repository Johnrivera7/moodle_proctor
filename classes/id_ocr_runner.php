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

namespace local_moodle_proctor;

/**
 * Server-side ID card OCR — Google Vision first, Python fallback.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class id_ocr_runner {
    /**
     * Whether any server-side ID OCR path is available.
     *
     * @return bool
     */
    public static function is_ready(): bool {
        return google_vision_ocr::is_configured() || python_runner::id_ocr_ready();
    }

    /**
     * Parse a still ID capture.
     *
     * @param string $imagepath Absolute image path under storage.
     * @param string $storagebase Storage root.
     * @param bool $debug Write debug artefacts when enabled.
     * @return array{success: bool, data: array, error: string, engine: string, log: string}
     */
    public static function parse_file(
        string $imagepath,
        string $storagebase,
        bool $debug = false,
        ?\stdClass $logctx = null
    ): array {
        $fail = [
            'success' => false,
            'data' => [],
            'error' => '',
            'engine' => '',
            'log' => '',
            'logid' => 0,
            'rawtext' => '',
            'errorcode' => '',
        ];

        $log = [];
        $storage = null;
        if ($logctx !== null) {
            $storage = new storage_manager();
        }

        if (google_vision_ocr::is_configured()) {
            if ($logctx !== null) {
                $limiterr = ocr_usage_manager::assert_can_use();
                if ($limiterr !== '') {
                    $fail['error'] = $limiterr;
                    $fail['errorcode'] = 'vision_limit_exceeded';
                    return $fail;
                }
            }
            $vision = google_vision_ocr::parse_id_card_file($imagepath);
            $log[] = 'google_vision: http=' . ($vision['httpcode'] ?? 0);
            if (!empty($vision['rawtext'])) {
                $log[] = 'rawtext_length=' . strlen($vision['rawtext']);
            }
            if ($logctx !== null && $storage !== null) {
                $fail['logid'] = ocr_usage_manager::record_vision_call($vision, $logctx, $storage, $imagepath);
            }
            if ($vision['success']) {
                $fail['success'] = true;
                $fail['data'] = $vision['data'];
                $fail['engine'] = 'google-vision';
                $fail['rawtext'] = (string) ($vision['rawtext'] ?? '');
                $fail['log'] = implode("\n", $log);
                if ($debug) {
                    $fail['log'] .= "\n\n--- OCR TEXT ---\n" . ($vision['rawtext'] ?? '');
                }
                return $fail;
            }
            // Google Vision is the configured engine: do not spawn the Python
            // EasyOCR fallback (heavy torch import) when a read fails.
            $log[] = 'google_vision_error: ' . ($vision['error'] ?? 'unknown');
            $fail['error'] = ($vision['error'] ?? '') ?: get_string('identity_data_read_failed', 'local_moodle_proctor');
            $fail['log'] = implode("\n", $log);
            return $fail;
        }

        if (python_runner::id_ocr_ready()) {
            $python = python_runner::run_id_card_ocr($imagepath, $storagebase, 'spa', $debug);
            $log[] = 'python: success=' . ($python['success'] ? 'yes' : 'no');
            if (!$python['success']) {
                $log[] = 'python_error: ' . ($python['error'] ?? '');
                $log[] = 'python_stderr: ' . ($python['stderr'] ?? '');
            }
            if ($python['success']) {
                $fail['success'] = true;
                $fail['data'] = $python['data'];
                $fail['engine'] = (string) ($python['data']['engine'] ?? 'python');
                $fail['log'] = implode("\n", $log);
                return $fail;
            }
            $fail['error'] = $python['error'] ?: get_string('identity_data_read_failed', 'local_moodle_proctor');
            $fail['log'] = implode("\n", $log);
            return $fail;
        }

        // Reached only when Google Vision is not configured and Python is not ready.
        $fail['error'] = get_string('idocr_server_unavailable', 'local_moodle_proctor');
        $fail['log'] = implode("\n", $log);
        return $fail;
    }
}
