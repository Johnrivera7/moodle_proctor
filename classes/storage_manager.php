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
 * Manages file storage on a shared or local writable disk path.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class storage_manager {
    /** @var string */
    protected $basepath;

    /**
     * Read the configured storage base path.
     */
    public function __construct() {
        $config = local_moodle_proctor_get_config();
        $this->basepath = rtrim((string) $config->storagepath, '/\\');
    }

    /**
     * Create storage directory if missing.
     *
     * @return bool
     */
    public function ensure_directory_exists(): bool {
        if ($this->basepath === '') {
            return false;
        }
        if (!is_dir($this->basepath)) {
            if (!@mkdir($this->basepath, 0770, true) && !is_dir($this->basepath)) {
                return false;
            }
        }
        return is_dir($this->basepath);
    }

    /**
     * Whether the storage directory exists (or can be created) and is writable.
     *
     * @return bool
     */
    public function is_ready(): bool {
        if ($this->basepath === '') {
            return false;
        }
        if (!$this->ensure_directory_exists()) {
            return false;
        }
        return is_writable($this->basepath);
    }

    /**
     * Absolute storage base path.
     *
     * @return string
     */
    public function get_basepath(): string {
        return $this->basepath;
    }

    /**
     * Verify storage is writable (creates test file).
     *
     * @return array{ok: bool, message: string}
     */
    public function verify(): array {
        if ($this->basepath === '') {
            return ['ok' => false, 'message' => get_string('storage_notconfigured', 'local_moodle_proctor')];
        }
        if (!is_dir($this->basepath)) {
            if (!$this->ensure_directory_exists()) {
                return ['ok' => false, 'message' => get_string('storage_createfailed', 'local_moodle_proctor', $this->basepath)];
            }
        }
        if (!is_writable($this->basepath)) {
            return ['ok' => false, 'message' => get_string('storage_notwritable', 'local_moodle_proctor')];
        }
        $testfile = $this->basepath . '/.proctor_write_test_' . time();
        $written = @file_put_contents($testfile, 'ok');
        if ($written === false) {
            return ['ok' => false, 'message' => get_string('storage_writefailed', 'local_moodle_proctor')];
        }
        @unlink($testfile);
        return ['ok' => true, 'message' => get_string('storage_ok', 'local_moodle_proctor')];
    }

    /**
     * Lightweight status check for admin settings (no worker.json sync).
     *
     * @return array{ok: bool, message: string}
     */
    public function check_status(): array {
        return $this->verify();
    }

    /**
     * Absolute path of a storage-relative path (parent references removed).
     *
     * @param string $relative
     * @return string absolute path
     */
    public function absolute_path(string $relative): string {
        $relative = ltrim(str_replace(['..', '\\'], ['', '/'], $relative), '/');
        return $this->basepath . '/' . $relative;
    }

    /**
     * Create a storage directory if missing and protect it from web access.
     *
     * @param string $dir relative directory
     */
    public function ensure_directory(string $dir): void {
        $path = $this->absolute_path($dir);
        if (!is_dir($path)) {
            mkdir($path, 0770, true);
        }
        $this->write_directory_guard($path);
    }

    /**
     * Deny direct HTTP access to queue/result folders when under webroot.
     *
     * @param string $dir Absolute directory path.
     */
    protected function write_directory_guard(string $dir): void {
        $htaccess = $dir . '/.htaccess';
        if (!is_file($htaccess)) {
            @file_put_contents($htaccess, "Require all denied\n");
        }
        $index = $dir . '/index.html';
        if (!is_file($index)) {
            @file_put_contents($index, '');
        }
    }

    /**
     * Save binary image data.
     *
     * @param string $relativepath e.g. enrollments/5/reference.jpg
     * @param string $binary
     * @return bool
     */
    public function save_file(string $relativepath, string $binary): bool {
        if (!$this->is_ready()) {
            return false;
        }
        $full = $this->absolute_path($relativepath);
        $dir = dirname($full);
        if (!is_dir($dir)) {
            mkdir($dir, 0770, true);
        }
        return file_put_contents($full, $binary) !== false;
    }

    /**
     * Read a stored file.
     *
     * @param string $relativepath
     * @return string|null
     */
    public function read_file(string $relativepath): ?string {
        $full = $this->absolute_path($relativepath);
        if (!is_file($full)) {
            return null;
        }
        return file_get_contents($full);
    }

    /**
     * Delete a stored file.
     *
     * @param string $relativepath
     * @return bool
     */
    public function delete_file(string $relativepath): bool {
        $full = $this->absolute_path($relativepath);
        if (is_file($full)) {
            return unlink($full);
        }
        return false;
    }

    /**
     * Build relative path for enrollment photo.
     *
     * @param int $userid
     * @param int $courseid
     * @return string
     */
    public function enrollment_photo_path(int $userid, int $courseid): string {
        return 'enrollments/' . $userid . '/course_' . $courseid . '/reference.jpg';
    }

    /**
     * Build relative path for the enrollment ID card photo.
     *
     * @param int $userid
     * @param int $courseid
     * @return string
     */
    public function enrollment_id_photo_path(int $userid, int $courseid): string {
        return 'enrollments/' . $userid . '/course_' . $courseid . '/id_card.jpg';
    }

    /** Liveness steps that store a face photo, in capture order. */
    public const LIVENESS_STEPS = ['center', 'turn1', 'turn2', 'front'];

    /**
     * Face photo taken at one liveness step (head straight or turned).
     *
     * @param int $userid
     * @param int $courseid
     * @param string $step One of LIVENESS_STEPS.
     * @return string
     */
    public function enrollment_liveness_path(int $userid, int $courseid, string $step): string {
        if (!in_array($step, self::LIVENESS_STEPS, true)) {
            throw new \coding_exception('Unknown liveness step: ' . $step);
        }
        return 'enrollments/' . $userid . '/course_' . $courseid . '/liveness_' . $step . '.jpg';
    }

    /**
     * Build relative path for session snapshot.
     *
     * @param int $courseid
     * @param int $quizid
     * @param int $attemptid
     * @param int $sequence
     * @return string
     */
    public function snapshot_path(int $courseid, int $quizid, int $attemptid, int $sequence): string {
        return sprintf(
            'sessions/%d/%d/%d/snap_%04d.jpg',
            $courseid,
            $quizid,
            $attemptid,
            $sequence
        );
    }

    /**
     * Queue job file for Python worker.
     *
     * @param int $snapshotid
     * @param string $imagepath relative path
     * @param string|null $referencepath relative enrollment reference photo
     * @return string|null job relative path
     */
    public function queue_analysis_job(int $snapshotid, string $imagepath, ?string $referencepath = null): ?string {
        $config = local_moodle_proctor_get_config();
        $job = [
            'snapshotid' => $snapshotid,
            'image' => $this->absolute_path($imagepath),
            'result' => $this->absolute_path('analysis_results/result_' . $snapshotid . '.json'),
            'created' => time(),
            'match_threshold' => (int) ($config->facematchthreshold ?? 55),
        ];
        if ($referencepath !== null && $referencepath !== '') {
            $job['reference_image'] = $this->absolute_path($referencepath);
        }
        $relpath = 'analysis_queue/job_' . $snapshotid . '.json';
        $this->ensure_directory('analysis_queue');
        if ($this->save_file($relpath, json_encode($job, JSON_PRETTY_PRINT))) {
            return $relpath;
        }
        return null;
    }
}
