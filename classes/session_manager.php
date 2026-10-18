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
 * Proctoring session lifecycle.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class session_manager {
    /** @var string Session in progress. */
    public const STATUS_ACTIVE = 'active';
    /** @var string Session finished. */
    public const STATUS_FINISHED = 'finished';

    /**
     * Fetch a session by id.
     *
     * @param int $id
     * @return \stdClass|null
     */
    public static function get_by_id(int $id): ?\stdClass {
        global $DB;
        return $DB->get_record('local_moodle_proctor_session', ['id' => $id]) ?: null;
    }

    /**
     * Fetch the session of a quiz attempt.
     *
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
     * Next snapshot sequence number for a session.
     *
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
     * Record a snapshot and optionally queue it for Python analysis.
     *
     * @param int $sessionid
     * @param string $filepath
     * @param int $sequence
     * @param bool $queue Queue a Python analysis job (false when it is analysed in the request).
     * @return \stdClass
     */
    public function add_snapshot(int $sessionid, string $filepath, int $sequence, bool $queue = true): \stdClass {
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
        if ($queue && !empty($config->pythonenabled) && !empty($config->enablefaceanalysis)) {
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
        $enroll = (new enrollment_manager())->find((int) $session->userid, (int) $session->courseid);
        $path = $enroll ? enrollment_manager::quiz_reference_path($enroll) : '';
        return $path !== '' ? $path : null;
    }

    /**
     * Mark the session of a quiz attempt as finished.
     *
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
     * Update the session last-activity time.
     *
     * @param int $sessionid
     */
    public function touch_heartbeat(int $sessionid): void {
        global $DB;
        $DB->set_field('local_moodle_proctor_session', 'timemodified', time(), ['id' => $sessionid]);
    }
}
