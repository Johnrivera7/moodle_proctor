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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Runs embedded Python face_counter.py via proc_open with strict argument validation.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class python_runner {
    /** @var int Max seconds for a single ID OCR subprocess. */
    public const ID_OCR_TIMEOUT = 60;

    /** @var int Default subprocess timeout in seconds. */
    public const DEFAULT_TIMEOUT = 120;

    /** @var int Maximum jobs processed per cron run. */
    public const MAX_JOBS_PER_RUN = 50;

    /**
     * Absolute path to plugin python/ directory.
     *
     * @return string
     */
    public static function python_dir(): string {
        global $CFG;
        return $CFG->dirroot . '/local/moodle_proctor/python';
    }

    /**
     * Path to face_counter.py script.
     *
     * @return string
     */
    public static function script_path(): string {
        return self::python_dir() . '/face_counter.py';
    }

    /**
     * Path to id_card_ocr.py script.
     *
     * @return string
     */
    public static function id_card_script_path(): string {
        return self::python_dir() . '/id_card_ocr.py';
    }

    /**
     * Path to venv bootstrap shell script.
     *
     * @return string
     */
    public static function bootstrap_script_path(): string {
        return self::python_dir() . '/venv_bootstrap.sh';
    }

    /**
     * Preferred venv directory (writable storage, fallback plugin dir).
     *
     * @return string
     */
    public static function venv_dir(): string {
        $storage = new storage_manager();
        if ($storage->is_ready()) {
            $storage->ensure_directory('python_venv');
            return $storage->absolute_path('python_venv');
        }
        return self::python_dir() . '/venv';
    }

    /**
     * Path to venv Python interpreter.
     *
     * @return string
     */
    public static function venv_python_binary(): string {
        $dir = self::venv_dir();
        $unix = $dir . '/bin/python';
        if (is_executable($unix)) {
            return $unix;
        }
        $win = $dir . '/Scripts/python.exe';
        if (is_executable($win)) {
            return $win;
        }
        return $unix;
    }

    /**
     * Whether the venv interpreter exists.
     *
     * @return bool
     */
    public static function venv_python_exists(): bool {
        $binary = self::venv_python_binary();
        return is_file($binary) && is_executable($binary);
    }

    /**
     * Whether OpenCV and numpy import successfully in the venv.
     *
     * @return bool
     */
    public static function venv_has_opencv(): bool {
        if (!self::venv_python_exists()) {
            return false;
        }
        $result = self::run_process(
            [self::venv_python_binary(), '-c', 'import cv2, numpy'],
            self::python_dir(),
            30
        );
        return $result['success'];
    }

    /**
     * Venv is ready only when OpenCV imports (not just when bin/python exists).
     *
     * @return bool
     */
    public static function venv_is_ready(): bool {
        return self::venv_has_opencv();
    }

    /**
     * Whether pytesseract imports successfully in the venv.
     *
     * @return bool
     */
    public static function venv_has_pytesseract(): bool {
        if (!self::venv_python_exists()) {
            return false;
        }
        $result = self::run_process(
            [self::venv_python_binary(), '-c', 'import pytesseract'],
            self::python_dir(),
            30
        );
        return $result['success'];
    }

    /**
     * Inspect the system Tesseract binary and the Spanish language pack.
     *
     * @return array{ok: bool, version: string, hasspa: bool, detail: string}
     */
    public static function tesseract_status(): array {
        $out = ['ok' => false, 'version' => '', 'hasspa' => false, 'detail' => ''];
        if (!function_exists('proc_open')) {
            $out['detail'] = get_string('python_proc_open_disabled', 'local_moodle_proctor');
            return $out;
        }

        $version = self::run_process(['tesseract', '--version'], self::python_dir(), 20);
        if (!$version['success'] && stripos($version['stdout'] . $version['stderr'], 'tesseract') === false) {
            $out['detail'] = self::sanitize_log($version['stderr'] ?: 'tesseract not found');
            return $out;
        }

        $out['ok'] = true;
        $firstline = strtok(trim($version['stdout'] . "\n" . $version['stderr']), "\n");
        $out['version'] = (string) $firstline;

        $langs = self::run_process(['tesseract', '--list-langs'], self::python_dir(), 20);
        $out['hasspa'] = (bool) preg_match('/^\s*spa\s*$/mi', $langs['stdout'] . $langs['stderr']);
        $out['detail'] = $out['version'];
        return $out;
    }

    /**
     * Whether server-side ID OCR can be used.
     *
     * Requires only the script plus the Tesseract binary and the spa language
     * pack. The Python venv (OpenCV + pytesseract) is built/healed lazily on the
     * first capture via {@see ensure_id_ocr_deps()}, so the browser uses the
     * server path as soon as Tesseract is installed on the host.
     *
     * @return bool
     */
    public static function id_ocr_ready(): bool {
        if (!is_file(self::id_card_script_path())) {
            return false;
        }
        if (!function_exists('proc_open')) {
            return false;
        }
        $tess = self::tesseract_status();
        return $tess['ok'] && $tess['hasspa'];
    }

    /**
     * Ensure the venv has OpenCV + pytesseract for ID OCR (installs if missing).
     *
     * Kept separate from {@see ensure_venv()} so a pytesseract failure never
     * breaks the face-analysis pipeline (which only needs OpenCV).
     *
     * @return array{ok: bool, message: string}
     */
    public static function ensure_id_ocr_deps(): array {
        $venv = self::ensure_venv();
        if (!$venv['ok']) {
            return $venv;
        }
        if (self::venv_has_pytesseract()) {
            return ['ok' => true, 'message' => 'ok'];
        }
        if (!function_exists('proc_open')) {
            return ['ok' => false, 'message' => get_string('python_proc_open_disabled', 'local_moodle_proctor')];
        }

        $reqfile = self::python_dir() . '/requirements.txt';
        $install = self::run_process(
            [self::venv_python_binary(), '-m', 'pip', 'install', '--no-cache-dir', '-r', $reqfile],
            self::python_dir(),
            1200
        );

        if (self::venv_has_pytesseract()) {
            return ['ok' => true, 'message' => 'ok'];
        }
        return [
            'ok' => false,
            'message' => self::sanitize_log($install['stderr'] ?: $install['stdout'] ?: 'pytesseract install failed'),
        ];
    }

    /**
     * Run id_card_ocr.py against a still capture and return decoded fields.
     *
     * @param string $imagepath Absolute path to the ID image (must live under storage).
     * @param string $storagebase Storage root for path validation.
     * @param string $lang Tesseract language (default spa).
     * @param bool $debug Write OCR sidecar JSON next to the image.
     * @return array{success: bool, data: array, error: string, stdout: string, stderr: string}
     */
    public static function run_id_card_ocr(
        string $imagepath,
        string $storagebase,
        string $lang = 'spa',
        bool $debug = false
    ): array {
        $fail = ['success' => false, 'data' => [], 'error' => '', 'stdout' => '', 'stderr' => ''];

        $normimage = self::normalize_path($imagepath);
        $normbase = self::normalize_path($storagebase);
        if ($normimage === '' || $normbase === '' || !str_starts_with($normimage, $normbase . '/')) {
            $fail['error'] = 'invalid image path';
            return $fail;
        }
        if (!is_file($normimage)) {
            $fail['error'] = 'image not found';
            return $fail;
        }

        $deps = self::ensure_id_ocr_deps();
        if (!$deps['ok']) {
            $fail['error'] = $deps['message'];
            return $fail;
        }

        $script = self::id_card_script_path();
        if (!is_file($script)) {
            $fail['error'] = 'id_card_ocr.py missing';
            return $fail;
        }

        $lang = preg_match('/^[a-z]{3}(\+[a-z]{3})*$/', $lang) ? $lang : 'spa';

        $command = [self::venv_python_binary(), $script, $normimage, $lang];
        if ($debug) {
            $command[] = 'debug';
        }

        $envextra = [];
        if ($debug) {
            $envextra['PROCTOR_OCR_DEBUG'] = '1';
        }

        $result = self::run_process(
            $command,
            self::python_dir(),
            self::ID_OCR_TIMEOUT,
            $envextra
        );

        if (!$result['success']) {
            $fail['error'] = self::sanitize_log($result['stderr'] ?: $result['stdout']);
            $fail['stdout'] = self::sanitize_log($result['stdout']);
            $fail['stderr'] = self::sanitize_log($result['stderr']);
            return $fail;
        }

        $data = json_decode(trim($result['stdout']), true);
        if (!is_array($data) || isset($data['error'])) {
            $fail['error'] = is_array($data) ? (string) ($data['error'] ?? 'ocr failed') : 'invalid ocr output';
            $fail['stdout'] = self::sanitize_log($result['stdout']);
            $fail['stderr'] = self::sanitize_log($result['stderr']);
            return $fail;
        }

        return [
            'success' => true,
            'data' => $data,
            'error' => '',
            'stdout' => self::sanitize_log($result['stdout']),
            'stderr' => self::sanitize_log($result['stderr']),
        ];
    }

    /**
     * Create venv and install pinned requirements if missing.
     *
     * @return array{ok: bool, message: string}
     */
    public static function ensure_venv(): array {
        if (self::venv_has_opencv()) {
            return ['ok' => true, 'message' => get_string('python_venv_ready', 'local_moodle_proctor')];
        }

        $bootstrap = self::bootstrap_script_path();
        if (!is_file($bootstrap)) {
            return [
                'ok' => false,
                'message' => get_string('python_bootstrap_missing', 'local_moodle_proctor'),
            ];
        }

        if (!function_exists('proc_open')) {
            return [
                'ok' => false,
                'message' => get_string('python_proc_open_disabled', 'local_moodle_proctor'),
            ];
        }

        $result = self::run_process(
            ['bash', $bootstrap],
            self::python_dir(),
            900,
            ['PROCTOR_VENV_DIR' => self::venv_dir()]
        );

        if (!$result['success']) {
            debugging('Moodle Proctor venv bootstrap failed: ' . $result['stderr'], DEBUG_DEVELOPER);
            return [
                'ok' => false,
                'message' => get_string('python_bootstrap_failed', 'local_moodle_proctor', (object) [
                    'code' => $result['exitcode'],
                    'error' => self::sanitize_log($result['stderr']),
                ]),
            ];
        }

        if (!self::venv_has_opencv()) {
            return [
                'ok' => false,
                'message' => get_string('python_packages_failed', 'local_moodle_proctor', (object) [
                    'error' => self::sanitize_log($result['stderr'] . ' ' . $result['stdout']),
                ]),
            ];
        }

        return ['ok' => true, 'message' => get_string('python_venv_created', 'local_moodle_proctor')];
    }

    /**
     * Validate job file path belongs to storage and matches job_{snapshotid}.json.
     *
     * @param string $jobpath Absolute job path.
     * @param string $storagebase Resolved storage root.
     * @return bool
     */
    public static function validate_job_path(string $jobpath, string $storagebase): bool {
        $jobpath = self::normalize_path($jobpath);
        $storagebase = self::normalize_path($storagebase);

        if ($jobpath === '' || $storagebase === '') {
            return false;
        }

        if (!is_file($jobpath)) {
            return false;
        }

        if (!str_starts_with($jobpath, $storagebase . '/')) {
            return false;
        }

        $basename = basename($jobpath);
        if (!preg_match('/^job_(\d+)\.json$/', $basename, $matches)) {
            return false;
        }

        return (int) $matches[1] > 0;
    }

    /**
     * Validate result JSON written by Python before DB import.
     *
     * @param array $data Decoded JSON.
     * @param int $expectedsnapshotid Expected snapshot id.
     * @return bool
     */
    public static function validate_result_payload(array $data, int $expectedsnapshotid): bool {
        if (!isset($data['snapshotid'], $data['face_count'], $data['processed'])) {
            return false;
        }
        if ((int) $data['snapshotid'] !== $expectedsnapshotid) {
            return false;
        }
        if (!is_int($data['face_count']) && !is_numeric($data['face_count'])) {
            return false;
        }
        if (!is_int($data['processed']) && !is_numeric($data['processed'])) {
            return false;
        }
        if (isset($data['faces']) && !is_array($data['faces'])) {
            return false;
        }
        return true;
    }

    /**
     * Local face recognition ready: venv with OpenCV plus the YuNet/SFace models shipped in python/models.
     *
     * @return bool
     */
    public static function local_face_engine_ready(): bool {
        $models = self::python_dir() . '/models';
        return is_file($models . '/face_detection_yunet_2023mar.onnx')
            && is_file($models . '/face_recognition_sface_2021dec.onnx')
            && self::venv_is_ready();
    }

    /**
     * Compare a live face with an enrollment photo using the local OpenCV script.
     *
     * @param string $referencebinary Enrollment JPEG.
     * @param string $livebinary Live JPEG.
     * @param int $threshold Score 0–100 below which the face is a mismatch.
     * @return array{ok: bool, matched: bool, similarity: float, reason: string, error: string,
     *     facecount: int, faces: array, imagewidth: int, imageheight: int, engine: string}
     */
    public static function compare_live_to_reference(string $referencebinary, string $livebinary, int $threshold): array {
        $fail = [
            'ok' => false,
            'matched' => false,
            'similarity' => 0.0,
            'reason' => 'error',
            'error' => '',
            'facecount' => -1,
            'faces' => [],
            'imagewidth' => 0,
            'imageheight' => 0,
            'engine' => '',
        ];

        if (!self::venv_is_ready()) {
            $fail['error'] = 'venv';
            return $fail;
        }

        $storage = new storage_manager();
        if (!$storage->is_ready()) {
            $fail['error'] = 'storage';
            return $fail;
        }

        $storage->ensure_directory('identity_checks');
        $id = random_int(1, 2000000000);
        $refrel = 'identity_checks/ref_' . $id . '.jpg';
        $liverel = 'identity_checks/live_' . $id . '.jpg';
        $jobrel = 'identity_checks/job_' . $id . '.json';
        $resultrel = 'identity_checks/result_' . $id . '.json';

        // An empty reference only counts faces (no identity check).
        $hasref = $referencebinary !== '';
        if (($hasref && !$storage->save_file($refrel, $referencebinary)) || !$storage->save_file($liverel, $livebinary)) {
            $fail['error'] = 'write';
            return $fail;
        }

        $job = [
            'snapshotid' => $id,
            'image' => $storage->absolute_path($liverel),
            'result' => $storage->absolute_path($resultrel),
            'match_threshold' => max(1, min(100, $threshold)),
        ];
        if ($hasref) {
            $job['reference_image'] = $storage->absolute_path($refrel);
        }
        $storage->save_file($jobrel, json_encode($job));

        $run = self::run_job($storage->absolute_path($jobrel), $storage->get_basepath());
        $resultpath = $storage->absolute_path($resultrel);
        $data = [];
        if (is_file($resultpath)) {
            $decoded = json_decode((string) file_get_contents($resultpath), true);
            if (is_array($decoded)) {
                $data = $decoded;
            }
            @unlink($resultpath);
        }
        @unlink($storage->absolute_path($refrel));
        @unlink($storage->absolute_path($liverel));

        $score = isset($data['identity_match_score']) ? (float) $data['identity_match_score'] : 0.0;
        $reason = (string) ($data['alert_reason'] ?? 'error');
        $matched = $reason === 'ok' && isset($data['identity_match_score']) && $score >= $threshold;

        return [
            'ok' => !empty($run['success']) && $data !== [],
            'matched' => $matched,
            'similarity' => $score,
            'reason' => $reason,
            'error' => (string) ($run['stderr'] ?? ''),
            'facecount' => (int) ($data['face_count'] ?? -1),
            'faces' => is_array($data['faces'] ?? null) ? $data['faces'] : [],
            'imagewidth' => (int) ($data['image_width'] ?? 0),
            'imageheight' => (int) ($data['image_height'] ?? 0),
            'engine' => (string) ($data['engine'] ?? ''),
        ];
    }

    /**
     * Run face_counter.py for one job file.
     *
     * @param string $jobpath Absolute path to job JSON.
     * @param string $storagebase Storage root for path validation.
     * @return array{success: bool, exitcode: int, stdout: string, stderr: string, snapshotid: int}
     */
    public static function run_job(string $jobpath, string $storagebase): array {
        $fail = [
            'success' => false,
            'exitcode' => -1,
            'stdout' => '',
            'stderr' => '',
            'snapshotid' => 0,
        ];

        if (!self::validate_job_path($jobpath, $storagebase)) {
            $fail['stderr'] = 'invalid job path';
            return $fail;
        }

        if (!self::venv_is_ready()) {
            $bootstrap = self::ensure_venv();
            if (!$bootstrap['ok']) {
                $fail['stderr'] = $bootstrap['message'];
                return $fail;
            }
        }

        $python = self::venv_python_binary();
        $script = self::script_path();
        if (!is_file($script)) {
            $fail['stderr'] = 'face_counter.py missing';
            return $fail;
        }

        preg_match('/^job_(\d+)\.json$/', basename($jobpath), $matches);
        $snapshotid = (int) ($matches[1] ?? 0);

        $result = self::run_process(
            [$python, $script, $jobpath],
            self::python_dir(),
            self::get_timeout()
        );

        $result['snapshotid'] = $snapshotid;
        return $result;
    }

    /**
     * Execute a subprocess with proc_open (argument array only — no shell interpolation).
     *
     * @param array $command Command and arguments.
     * @param string $cwd Working directory.
     * @param int $timeout Seconds before kill.
     * @return array{success: bool, exitcode: int, stdout: string, stderr: string}
     */
    public static function run_process(
        array $command,
        string $cwd,
        int $timeout = self::DEFAULT_TIMEOUT,
        array $envextra = []
    ): array {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $env = null;
        if ($envextra !== []) {
            $env = [];
            foreach ($_SERVER as $key => $value) {
                if (is_string($key) && is_string($value)) {
                    $env[$key] = $value;
                }
            }
            foreach ($envextra as $key => $value) {
                $env[$key] = (string) $value;
            }
        }

        $process = @proc_open($command, $descriptors, $pipes, $cwd, $env, ['bypass_shell' => true]);
        if (!is_resource($process)) {
            return [
                'success' => false,
                'exitcode' => -1,
                'stdout' => '',
                'stderr' => 'proc_open failed',
            ];
        }

        fclose($pipes[0]);
        stream_set_blocking($pipes[1], false);
        stream_set_blocking($pipes[2], false);

        $stdout = '';
        $stderr = '';
        $start = time();

        while (true) {
            $stdout .= stream_get_contents($pipes[1]);
            $stderr .= stream_get_contents($pipes[2]);

            $status = proc_get_status($process);
            if (!$status['running']) {
                break;
            }

            if ((time() - $start) > $timeout) {
                proc_terminate($process, 9);
                $stderr .= ' (timeout after ' . $timeout . 's)';
                break;
            }
            usleep(100000);
        }

        fclose($pipes[1]);
        fclose($pipes[2]);

        $exitcode = proc_close($process);
        if ($exitcode === -1 && isset($status['exitcode'])) {
            $exitcode = (int) $status['exitcode'];
        }

        return [
            'success' => ($exitcode === 0),
            'exitcode' => $exitcode,
            'stdout' => $stdout,
            'stderr' => self::sanitize_log($stderr),
        ];
    }

    /**
     * Configured subprocess timeout.
     *
     * @return int
     */
    public static function get_timeout(): int {
        $config = local_moodle_proctor_get_config();
        $timeout = (int) ($config->pythontimeout ?? self::DEFAULT_TIMEOUT);
        return max(30, min(600, $timeout));
    }

    /**
     * HTML status for admin settings.
     *
     * @return string
     */
    public static function status_html(): string {
        $lines = [];
        $script = self::script_path();
        $lines[] = is_file($script)
            ? get_string('python_script_ok', 'local_moodle_proctor')
            : get_string('python_script_missing', 'local_moodle_proctor');

        if (self::venv_has_opencv()) {
            $lines[] = get_string('python_venv_ready', 'local_moodle_proctor') . ' (' . s(self::venv_dir()) . ')';
        } else if (self::venv_python_exists()) {
            $lines[] = get_string('python_venv_packages_pending', 'local_moodle_proctor', (object) [
                'path' => self::venv_dir(),
            ]);
        } else if (!function_exists('proc_open')) {
            $lines[] = get_string('python_proc_open_disabled', 'local_moodle_proctor');
        } else {
            $lines[] = get_string('python_venv_pending', 'local_moodle_proctor', (object) [
                'path' => self::venv_dir(),
            ]);
        }

        $tess = self::tesseract_status();
        if ($tess['ok'] && $tess['hasspa']) {
            $lines[] = get_string('tesseract_ready', 'local_moodle_proctor', (object) ['version' => s($tess['version'])]);
        } else if ($tess['ok']) {
            $lines[] = get_string('tesseract_nospa', 'local_moodle_proctor');
        } else {
            $lines[] = get_string('tesseract_missing', 'local_moodle_proctor');
        }

        $testurl = new \moodle_url('/local/moodle_proctor/python_test.php');
        $lines[] = '<a href="' . $testurl->out(false) . '">' .
            get_string('python_test_link', 'local_moodle_proctor') . '</a>';

        return implode('<br />', $lines);
    }

    /**
     * Bootstrap venv, verify OpenCV, and install OCR deps (EasyOCR / pytesseract) if missing.
     *
     * @return array{ok: bool, message: string, detail: string}
     */
    public static function run_diagnostic(): array {
        $bootstrap = self::ensure_venv();
        if (!$bootstrap['ok']) {
            return ['ok' => false, 'message' => $bootstrap['message'], 'detail' => ''];
        }

        $python = self::venv_python_binary();
        $result = self::run_process(
            [$python, '-c', 'import cv2, numpy; print(cv2.__version__)'],
            self::python_dir(),
            30
        );

        if (!$result['success']) {
            return [
                'ok' => false,
                'message' => get_string('python_diagnostic_failed', 'local_moodle_proctor'),
                'detail' => self::sanitize_log($result['stderr'] ?: $result['stdout']),
            ];
        }

        $opencvversion = trim($result['stdout']);
        $detaillines = [self::venv_dir()];

        $ocrdeps = self::ensure_id_ocr_deps();
        $tess = self::tesseract_status();
        if ($ocrdeps['ok'] && self::venv_has_pytesseract() && $tess['ok'] && $tess['hasspa']) {
            $detaillines[] = get_string('python_diagnostic_pytesseract_only', 'local_moodle_proctor');
            $message = get_string('python_diagnostic_ok', 'local_moodle_proctor', (object) [
                'version' => $opencvversion,
            ]);
        } else {
            $message = get_string('python_diagnostic_ok', 'local_moodle_proctor', (object) [
                'version' => $opencvversion,
            ]);
        }

        if ($tess['ok'] && $tess['hasspa']) {
            $detaillines[] = get_string('tesseract_ready', 'local_moodle_proctor', (object) [
                'version' => s($tess['version']),
            ]);
        }

        return [
            'ok' => true,
            'message' => $message,
            'detail' => implode("\n", $detaillines),
        ];
    }

    /**
     * Strip sensitive content from subprocess logs.
     *
     * @param string $text Log text.
     * @return string
     */
    protected static function sanitize_log(string $text): string {
        $text = preg_replace('/\/[^\s]+\.(jpg|jpeg|png)/i', '[image]', $text ?? '');
        return substr(trim((string) $text), 0, 2000);
    }

    /**
     * Normalize path for prefix checks.
     *
     * @param string $path Path.
     * @return string
     */
    protected static function normalize_path(string $path): string {
        $real = realpath($path);
        if ($real !== false) {
            return rtrim(str_replace('\\', '/', $real), '/');
        }
        return rtrim(str_replace('\\', '/', $path), '/');
    }
}
