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
 * Proctoring enrollment (consent + reference photo).
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class enrollment_manager {
    /** @var int Enrollment started but not finished. */
    public const STATUS_PENDING = 0;
    /** @var int Enrollment finished. */
    public const STATUS_COMPLETE = 1;

    /**
     * Fetch the enrollment record for a user and course.
     *
     * @param int $userid
     * @param int $courseid 0 = site-wide
     * @return \stdClass|null
     */
    public function get(int $userid, int $courseid = 0): ?\stdClass {
        global $DB;
        $record = $DB->get_record('local_moodle_proctor_enroll', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);
        return $record ?: null;
    }

    /**
     * Whether the user has a complete, consented, face-verified and unexpired enrollment.
     *
     * @param int $userid
     * @param int $courseid
     * @return bool
     */
    public function is_complete(int $userid, int $courseid = 0): bool {
        $config = local_moodle_proctor_get_config();
        if (empty($config->requireenrollment)) {
            return true;
        }
        $enroll = $this->find($userid, $courseid);
        return $enroll && (int) $enroll->status === self::STATUS_COMPLETE && !empty($enroll->consent)
            && !empty($enroll->faceverified) && !self::is_expired($enroll);
    }

    /**
     * Enrollment for the course, falling back to a site-wide one.
     *
     * @param int $userid
     * @param int $courseid
     * @return \stdClass|null
     */
    public function find(int $userid, int $courseid): ?\stdClass {
        $enroll = $this->get($userid, $courseid);
        if (!$enroll && $courseid > 0) {
            $enroll = $this->get($userid, 0);
        }
        return $enroll;
    }

    /**
     * Days an identity verification stays valid (setting "enrollmentvalidity"; 0 = never expires).
     *
     * @return int
     */
    public static function validity_days(): int {
        return max(0, (int) (local_moodle_proctor_get_config()->enrollmentvalidity ?? 0));
    }

    /**
     * Whether a completed enrollment is older than the configured validity.
     *
     * @param \stdClass $enroll
     * @return bool
     */
    public static function is_expired(\stdClass $enroll): bool {
        $days = self::validity_days();
        return $days > 0 && (int) $enroll->timemodified < time() - $days * DAYSECS;
    }

    /**
     * Stored image used as the reference face during quizzes (setting "quizreference"):
     * "face" = frontal photo taken in the liveness step (same camera conditions, cropped to the
     * face, already checked against the ID card at enrollment); "idcard" = the ID card photo.
     * Falls back to the other one when missing.
     *
     * @param \stdClass $enroll
     * @return string Relative storage path, '' when none.
     */
    public static function quiz_reference_path(\stdClass $enroll): string {
        $face = (string) ($enroll->photopath ?? '');
        $idcard = (string) ($enroll->idphotopath ?? '');
        $choice = (string) (local_moodle_proctor_get_config()->quizreference ?? 'face');
        if ($choice === 'idcard') {
            return $idcard !== '' ? $idcard : $face;
        }
        return $face !== '' ? $face : $idcard;
    }

    /**
     * Save enrollment with consent and optional photo.
     *
     * @param int $userid
     * @param int $courseid
     * @param bool $consent
     * @param string|null $photobinary JPEG binary
     * @return \stdClass
     */
    public function save(int $userid, int $courseid, bool $consent, ?string $photobinary = null): \stdClass {
        global $DB;

        $storage = new storage_manager();
        $now = time();
        $record = $this->get($userid, $courseid);
        if (!$record) {
            $record = (object) [
                'userid' => $userid,
                'courseid' => $courseid,
                'consent' => 0,
                'consentip' => '',
                'photopath' => '',
                'status' => self::STATUS_PENDING,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $record->id = $DB->insert_record('local_moodle_proctor_enroll', $record);
        }

        $record->consent = $consent ? 1 : 0;
        $record->consentip = getremoteaddr();
        $record->timemodified = $now;

        if ($photobinary !== null && $storage->is_ready()) {
            $relpath = $storage->enrollment_photo_path($userid, $courseid);
            if ($storage->save_file($relpath, $photobinary)) {
                $record->photopath = $relpath;
            }
        }

        if ($record->consent && !empty($record->photopath) && !empty($record->faceverified)) {
            $record->status = self::STATUS_COMPLETE;
        }

        $DB->update_record('local_moodle_proctor_enroll', $record);
        return $record;
    }

    /**
     * Save identity verification enrollment (ID card + live face + metadata).
     *
     * @param int $userid
     * @param int $courseid
     * @param bool $consent
     * @param string $idbinary
     * @param string $facebinary
     * @param float $matchscore
     * @param array $detail
     * @param array $livenessbinaries JPEG per liveness step (step => binary), see storage_manager::LIVENESS_STEPS.
     * @return \stdClass
     */
    public function save_identity(
        int $userid,
        int $courseid,
        bool $consent,
        string $idbinary,
        string $facebinary,
        float $matchscore,
        array $detail,
        array $livenessbinaries = []
    ): \stdClass {
        global $DB;

        $storage = new storage_manager();
        $now = time();
        $record = $this->get($userid, $courseid);
        if (!$record) {
            $record = (object) [
                'userid' => $userid,
                'courseid' => $courseid,
                'consent' => 0,
                'consentip' => '',
                'photopath' => '',
                'idphotopath' => '',
                'idrut' => '',
                'idfullname' => '',
                'faceverified' => 0,
                'facematchscore' => null,
                'verifydetail' => '',
                'status' => self::STATUS_PENDING,
                'timecreated' => $now,
                'timemodified' => $now,
            ];
            $record->id = $DB->insert_record('local_moodle_proctor_enroll', $record);
        }

        $record->consent = $consent ? 1 : 0;
        $record->consentip = getremoteaddr();
        $record->timemodified = $now;
        $record->faceverified = 1;
        $record->facematchscore = $matchscore;
        $record->idrut = rut_helper::format($detail['rut'] ?? '');
        $record->idfullname = $detail['fullname'] ?? '';

        // Only the server decides which liveness photos exist; never trust the browser's list.
        $detail['livenessphotos'] = [];
        if ($storage->is_ready()) {
            foreach (storage_manager::LIVENESS_STEPS as $step) {
                $path = $storage->enrollment_liveness_path($userid, $courseid, $step);
                $storage->delete_file($path);
                if (isset($livenessbinaries[$step]) && $storage->save_file($path, $livenessbinaries[$step])) {
                    $detail['livenessphotos'][] = $step;
                }
            }
        }
        $record->verifydetail = json_encode($detail, JSON_UNESCAPED_UNICODE);

        if ($storage->is_ready()) {
            $idpath = $storage->enrollment_id_photo_path($userid, $courseid);
            $facepath = $storage->enrollment_photo_path($userid, $courseid);
            if ($storage->save_file($idpath, $idbinary)) {
                $record->idphotopath = $idpath;
            }
            if ($storage->save_file($facepath, $facebinary)) {
                $record->photopath = $facepath;
            }
        }

        if ($record->consent && !empty($record->photopath) && !empty($record->idphotopath) && !empty($record->faceverified)) {
            $record->status = self::STATUS_COMPLETE;
        }

        $DB->update_record('local_moodle_proctor_enroll', $record);
        return $record;
    }

    /**
     * Liveness steps that have a stored photo for this enrollment.
     *
     * @param \stdClass $record Enrollment record.
     * @return string[]
     */
    public static function liveness_photo_steps(\stdClass $record): array {
        $detail = json_decode((string) ($record->verifydetail ?? ''), true);
        $steps = is_array($detail) && is_array($detail['livenessphotos'] ?? null) ? $detail['livenessphotos'] : [];
        return array_values(array_intersect(storage_manager::LIVENESS_STEPS, $steps));
    }

    /**
     * Delete every image stored for an enrollment (ID card, face reference, liveness photos).
     *
     * @param \stdClass $record Enrollment record.
     */
    public static function delete_files(\stdClass $record): void {
        $storage = new storage_manager();
        if (!$storage->is_ready()) {
            return;
        }
        foreach ([(string) ($record->photopath ?? ''), (string) ($record->idphotopath ?? '')] as $path) {
            if ($path !== '') {
                $storage->delete_file($path);
            }
        }
        foreach (storage_manager::LIVENESS_STEPS as $step) {
            $storage->delete_file($storage->enrollment_liveness_path((int) $record->userid, (int) $record->courseid, $step));
        }
    }
}
