<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

/**
 * Proctoring enrollment (consent + reference photo).
 */
class enrollment_manager {

    public const STATUS_PENDING = 0;
    public const STATUS_COMPLETE = 1;

    /**
     * @param int $userid
     * @param int $courseid 0 = site-wide
     * @return stdClass|null
     */
    public function get(int $userid, int $courseid = 0): ?stdClass {
        global $DB;
        $record = $DB->get_record('local_moodle_proctor_enroll', [
            'userid' => $userid,
            'courseid' => $courseid,
        ]);
        return $record ?: null;
    }

    /**
     * @param int $userid
     * @param int $courseid
     * @return bool
     */
    public function is_complete(int $userid, int $courseid = 0): bool {
        $config = local_moodle_proctor_get_config();
        if (empty($config->requireenrollment)) {
            return true;
        }
        $enroll = $this->get($userid, $courseid);
        if (!$enroll) {
            $enroll = $this->get($userid, 0);
        }
        return $enroll && (int) $enroll->status === self::STATUS_COMPLETE && !empty($enroll->consent);
    }

    /**
     * Save enrollment with consent and optional photo.
     *
     * @param int $userid
     * @param int $courseid
     * @param bool $consent
     * @param string|null $photobinary JPEG binary
     * @return stdClass
     */
    public function save(int $userid, int $courseid, bool $consent, ?string $photobinary = null): stdClass {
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

        if ($record->consent && !empty($record->photopath)) {
            $record->status = self::STATUS_COMPLETE;
        }

        $DB->update_record('local_moodle_proctor_enroll', $record);
        return $record;
    }
}
