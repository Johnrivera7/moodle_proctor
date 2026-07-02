<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

/**
 * Verifies server requirements for Moodle Proctor.
 */
class install_checker {

    /**
     * @return array<int, array{ok: bool, label: string, detail: string}>
     */
    public static function check_all(): array {
        $checks = [];

        $checks[] = self::check_php_version();
        foreach (['json', 'fileinfo', 'mbstring', 'curl'] as $ext) {
            $checks[] = self::check_extension($ext);
        }
        $checks[] = self::check_proc_open();
        $checks[] = self::check_python3();
        $checks[] = self::check_storage();
        $checks[] = self::check_python_script();
        $checks[] = self::check_python_venv();
        $checks[] = self::check_google_vision();
        // Only probe the Python ID-OCR fallback (Tesseract/EasyOCR) when Google
        // Vision is not the configured engine. Importing EasyOCR is heavy (loads
        // torch), so we avoid spawning it on admin pages when Vision handles OCR.
        if (google_vision_ocr::is_configured()) {
            $checks[] = self::check_ocr_engine_vision();
        } else {
            $checks[] = self::check_tesseract();
            $checks[] = self::check_easyocr();
        }

        return $checks;
    }

    /**
     * Informational entry shown when Google Vision is the active OCR engine and
     * the Python fallback is intentionally not used.
     *
     * @return array{ok: bool, required: bool, label: string, detail: string}
     */
    protected static function check_ocr_engine_vision(): array {
        return [
            'ok' => true,
            'required' => false,
            'label' => get_string('install_check_ocr_engine', 'local_moodle_proctor'),
            'detail' => get_string('install_check_ocr_vision', 'local_moodle_proctor'),
        ];
    }

    /**
     * @return bool
     */
    public static function all_required_ok(): bool {
        foreach (self::check_all() as $check) {
            if (!$check['ok'] && !empty($check['required'])) {
                return false;
            }
        }
        return true;
    }

    /**
     * @return string
     */
    public static function status_html(): string {
        $lines = [];
        foreach (self::check_all() as $check) {
            $icon = $check['ok'] ? '✅' : ($check['required'] ?? true ? '❌' : '⚠️');
            $lines[] = $icon . ' <strong>' . s($check['label']) . '</strong> — ' . s($check['detail']);
        }
        return implode('<br />', $lines);
    }

    /**
     * @return array{ok: bool, required: bool, label: string, detail: string}
     */
    protected static function check_php_version(): array {
        global $CFG;
        $required = '8.2.0';
        if (!empty($CFG->version) && (int) $CFG->version >= 2025041400) {
            $required = '8.2.0';
        }
        $ok = version_compare(PHP_VERSION, $required, '>=');
        return [
            'ok' => $ok,
            'required' => true,
            'label' => get_string('install_check_php', 'local_moodle_proctor'),
            'detail' => get_string('install_check_php_detail', 'local_moodle_proctor', (object) [
                'version' => PHP_VERSION,
                'required' => $required,
            ]),
        ];
    }

    /**
     * @param string $ext
     * @return array{ok: bool, required: bool, label: string, detail: string}
     */
    protected static function check_extension(string $ext): array {
        $ok = extension_loaded($ext);
        return [
            'ok' => $ok,
            'required' => true,
            'label' => get_string('install_check_extension', 'local_moodle_proctor', (object) ['ext' => $ext]),
            'detail' => $ok
                ? get_string('install_check_ok', 'local_moodle_proctor')
                : get_string('install_check_extension_missing', 'local_moodle_proctor'),
        ];
    }

    /**
     * @return array{ok: bool, required: bool, label: string, detail: string}
     */
    protected static function check_proc_open(): array {
        $disabled = array_map('trim', explode(',', (string) ini_get('disable_functions')));
        $ok = function_exists('proc_open') && !in_array('proc_open', $disabled, true);
        return [
            'ok' => $ok,
            'required' => false,
            'label' => get_string('install_check_proc_open', 'local_moodle_proctor'),
            'detail' => $ok
                ? get_string('install_check_ok', 'local_moodle_proctor')
                : get_string('python_proc_open_disabled', 'local_moodle_proctor'),
        ];
    }

    /**
     * @return array{ok: bool, required: bool, label: string, detail: string}
     */
    protected static function check_python3(): array {
        $ok = false;
        $detail = get_string('install_check_python_missing', 'local_moodle_proctor');
        if (function_exists('proc_open')) {
            $result = python_runner::run_process(['python3', '--version'], sys_get_temp_dir(), 10);
            if ($result['success'] || str_contains($result['stdout'] . $result['stderr'], 'Python')) {
                $ok = true;
                $detail = trim($result['stdout'] . ' ' . $result['stderr']);
            }
        }
        return [
            'ok' => $ok,
            'required' => false,
            'label' => get_string('install_check_python3', 'local_moodle_proctor'),
            'detail' => $detail,
        ];
    }

    /**
     * @return array{ok: bool, required: bool, label: string, detail: string}
     */
    protected static function check_storage(): array {
        $storage = new storage_manager();
        $verify = $storage->verify();
        return [
            'ok' => $verify['ok'],
            'required' => true,
            'label' => get_string('install_check_storage', 'local_moodle_proctor'),
            'detail' => $verify['ok'] ? ($storage->get_basepath() . ' — ' . $verify['message']) : $verify['message'],
        ];
    }

    /**
     * @return array{ok: bool, required: bool, label: string, detail: string}
     */
    protected static function check_python_script(): array {
        $ok = is_file(python_runner::script_path());
        return [
            'ok' => $ok,
            'required' => false,
            'label' => get_string('install_check_script', 'local_moodle_proctor'),
            'detail' => $ok
                ? get_string('python_script_ok', 'local_moodle_proctor')
                : get_string('python_script_missing', 'local_moodle_proctor'),
        ];
    }

    /**
     * @return array{ok: bool, required: bool, label: string, detail: string}
     */
    protected static function check_python_venv(): array {
        $dir = python_runner::venv_dir();
        if (python_runner::venv_has_opencv()) {
            $ok = true;
            $detail = get_string('python_venv_ready', 'local_moodle_proctor') . ' — ' . $dir;
        } else if (python_runner::venv_python_exists()) {
            $ok = false;
            $detail = get_string('install_check_venv_packages', 'local_moodle_proctor', (object) ['path' => $dir]);
        } else {
            $ok = false;
            $detail = get_string('install_check_venv_pending', 'local_moodle_proctor', (object) ['path' => $dir]);
        }
        return [
            'ok' => $ok,
            'required' => false,
            'label' => get_string('install_check_venv', 'local_moodle_proctor'),
            'detail' => $detail,
        ];
    }

    /**
     * Google Cloud Vision API (recommended ID OCR).
     *
     * @return array{ok: bool, required: bool, label: string, detail: string}
     */
    protected static function check_google_vision(): array {
        $status = google_vision_ocr::status();
        return [
            'ok' => $status['ok'],
            'required' => false,
            'label' => get_string('install_check_googlevision', 'local_moodle_proctor'),
            'detail' => $status['detail'],
        ];
    }

    /**
     * Tesseract OCR binary + Spanish language pack (server-side ID OCR).
     *
     * @return array{ok: bool, required: bool, label: string, detail: string}
     */
    protected static function check_tesseract(): array {
        $status = python_runner::tesseract_status();
        if ($status['ok'] && $status['hasspa']) {
            $ok = true;
            $detail = get_string('tesseract_ready', 'local_moodle_proctor', (object) ['version' => $status['version']]);
        } else if ($status['ok']) {
            $ok = false;
            $detail = get_string('tesseract_nospa', 'local_moodle_proctor');
        } else {
            $ok = false;
            $detail = get_string('tesseract_missing', 'local_moodle_proctor');
        }
        return [
            'ok' => $ok,
            'required' => false,
            'label' => get_string('install_check_tesseract', 'local_moodle_proctor'),
            'detail' => $detail,
        ];
    }

    /**
     * EasyOCR in Python venv (recommended for ID reading).
     *
     * @return array{ok: bool, required: bool, label: string, detail: string}
     */
    protected static function check_easyocr(): array {
        if (python_runner::venv_has_easyocr()) {
            $ok = true;
            $detail = get_string('easyocr_ready', 'local_moodle_proctor');
        } else {
            $ok = false;
            $detail = get_string('easyocr_pending', 'local_moodle_proctor');
        }
        return [
            'ok' => $ok,
            'required' => false,
            'label' => get_string('install_check_easyocr', 'local_moodle_proctor'),
            'detail' => $detail,
        ];
    }
}
