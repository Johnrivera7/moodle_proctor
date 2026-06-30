<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Proctoring session lifecycle.
 */
class session_manager {

    public const STATUS_ACTIVE = 'active';
    public const STATUS_FINISHED = 'finished';

    /**
     * @param int $id
     * @return \stdClass|null
     */
    public static function get_by_id(int $id): ?\stdClass {
        global $DB;
        return $DB->get_record('local_moodle_proctor_session', ['id' => $id]) ?: null;
    }

    /**
     * @param int $attemptid
     * @return \stdClass|null
     */
    public static function get_by_attempt(int $attemptid): ?\stdClass {
        global $DB;
        return $DB->get_record('local_moodle_proctor_session', ['attemptid' => $attemptid]) ?: null;
    }

    /**
     * Start or resume session for attempt.
     *
     * @param int $userid
     * @param int $courseid
     * @param int $quizid
     * @param int $attemptid
     * @return \stdClass
     */
    public function start(int $userid, int $courseid, int $quizid, int $attemptid): \stdClass {
        global $DB;

        $existing = self::get_by_attempt($attemptid);
        if ($existing) {
            return $existing;
        }

        $now = time();
        $record = (object) [
            'userid' => $userid,
            'courseid' => $courseid,
            'quizid' => $quizid,
            'attemptid' => $attemptid,
            'status' => self::STATUS_ACTIVE,
            'incidentcount' => 0,
            'timestarted' => $now,
            'timefinished' => 0,
            'timecreated' => $now,
            'timemodified' => $now,
        ];
        $record->id = $DB->insert_record('local_moodle_proctor_session', $record);
        return $record;
    }

    /**
     * @param int $sessionid
     * @return int next snapshot sequence number
     */
    public function next_sequence(int $sessionid): int {
        global $DB;
        $max = $DB->get_field_sql(
            'SELECT MAX(sequence) FROM {local_moodle_proctor_snapshot} WHERE sessionid = ?',
            [$sessionid]
        );
        return ((int) $max) + 1;
    }

    /**
     * @param int $sessionid
     * @param string $filepath
     * @param int $sequence
     * @return \stdClass
     */
    public function add_snapshot(int $sessionid, string $filepath, int $sequence): \stdClass {
        global $DB;

        $snap = (object) [
            'sessionid' => $sessionid,
            'filepath' => $filepath,
            'sequence' => $sequence,
            'facecount' => -1,
            'alert' => 0,
            'analyzed' => 0,
            'timecreated' => time(),
        ];
        $snap->id = $DB->insert_record('local_moodle_proctor_snapshot', $snap);

        $config = local_moodle_proctor_get_config();
        if (!empty($config->pythonenabled) && !empty($config->enablefaceanalysis)) {
            $storage = new storage_manager();
            $referencepath = self::resolve_reference_photo_path($sessionid);
            $jobpath = $storage->queue_analysis_job((int) $snap->id, $filepath, $referencepath);
            if ($jobpath) {
                $DB->insert_record('local_moodle_proctor_analysis', (object) [
                    'snapshotid' => $snap->id,
                    'jobpath' => $jobpath,
                    'resultpath' => 'analysis_results/result_' . $snap->id . '.json',
                    'status' => 'pending',
                    'timecreated' => time(),
                    'timeprocessed' => 0,
                ]);
            }
        }

        return $snap;
    }

    /**
     * Enrollment reference face path for identity comparison during quiz.
     *
     * @param int $sessionid Session id.
     * @return string|null Relative storage path.
     */
    protected static function resolve_reference_photo_path(int $sessionid): ?string {
        global $DB;
        $session = $DB->get_record('local_moodle_proctor_session', ['id' => $sessionid], 'userid,courseid');
        if (!$session) {
            return null;
        }
        $enrollment = new enrollment_manager();
        $enroll = $enrollment->get((int) $session->userid, (int) $session->courseid);
        if (!$enroll && (int) $session->courseid > 0) {
            $enroll = $enrollment->get((int) $session->userid, 0);
        }
        if (!$enroll || empty($enroll->photopath)) {
            return null;
        }
        return (string) $enroll->photopath;
    }

    /**
     * @param int $attemptid
     */
    public static function finish_by_attempt(int $attemptid): void {
        global $DB;
        $session = self::get_by_attempt($attemptid);
        if (!$session || $session->status === self::STATUS_FINISHED) {
            return;
        }
        $session->status = self::STATUS_FINISHED;
        $session->timefinished = time();
        $session->timemodified = time();
        $DB->update_record('local_moodle_proctor_session', $session);
    }

    /**
     * @param int $sessionid
     */
    public function touch_heartbeat(int $sessionid): void {
        global $DB;
        $DB->set_field('local_moodle_proctor_session', 'timemodified', time(), ['id' => $sessionid]);
    }
}
