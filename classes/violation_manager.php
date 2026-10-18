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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Academic integrity violations: evidence, server-side attempt block, notifications and
 * the teacher's "give another chance" release. Every violation stays in the history.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class violation_manager {
    /** @var int Attempt blocked until a teacher releases it. */
    public const STATUS_BLOCKED = 1;
    /** @var int Released by a teacher. */
    public const STATUS_RELEASED = 0;
    /** @var int Recorded (and notified) without blocking. */
    public const STATUS_RECORDED = 2;

    /** @var string[] Reasons that can become a violation (see quiz_rules::RULE_INCIDENTS). */
    public const REASONS = ['multiple_faces', 'identity_mismatch', 'no_face', 'tab_switch', 'ai_tool',
        'copy_paste', 'screen', 'incident_total'];

    /** @var int Do not re-notify the same reason for the same attempt within this many seconds. */
    protected const NOTIFY_COOLDOWN = 900;

    /**
     * Whether violations block the attempt.
     *
     * @return bool Block attempts (true) or only record and notify (false).
     */
    public static function blocks(): bool {
        return (string) (local_moodle_proctor_get_config()->violationaction ?? 'block') === 'block';
    }

    /**
     * Open block for an attempt, if any.
     *
     * @param int $attemptid
     * @return \stdClass|null
     */
    public static function get_block(int $attemptid): ?\stdClass {
        global $DB;
        if ($attemptid <= 0) {
            return null;
        }
        $records = $DB->get_records(
            'local_moodle_proctor_violation',
            ['attemptid' => $attemptid, 'status' => self::STATUS_BLOCKED],
            'timecreated DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Open block on any attempt of this user in this quiz (a new attempt must not bypass it).
     *
     * @param int $userid
     * @param int $quizid
     * @return \stdClass|null
     */
    public static function get_quiz_block(int $userid, int $quizid): ?\stdClass {
        global $DB;
        $records = $DB->get_records(
            'local_moodle_proctor_violation',
            ['userid' => $userid, 'quizid' => $quizid, 'status' => self::STATUS_BLOCKED],
            'timecreated DESC',
            '*',
            0,
            1
        );
        return $records ? reset($records) : null;
    }

    /**
     * Record a violation for a proctoring session.
     *
     * @param \stdClass $session Session record (userid, courseid, quizid, attemptid).
     * @param string $reason One of REASONS.
     * @param int $snapshotid Snapshot that shows it (0 if none).
     * @param string $evidence JPEG bytes of the evidence image ('' if none).
     * @param array $detail Engine, similarity, threshold, face count…
     * @param bool|null $block Block the attempt (the quiz rule decides); null = site default.
     * @return \stdClass The violation record.
     */
    public static function record(
        \stdClass $session,
        string $reason,
        int $snapshotid,
        string $evidence,
        array $detail,
        ?bool $block = null
    ): \stdClass {
        global $DB;

        $block = $block ?? self::blocks();
        $alreadyblocked = self::get_block((int) $session->attemptid) !== null;
        $status = ($block && !$alreadyblocked) ? self::STATUS_BLOCKED : self::STATUS_RECORDED;
        $now = time();
        $recent = $DB->record_exists_select(
            'local_moodle_proctor_violation',
            'attemptid = ? AND reason = ? AND timecreated > ?',
            [(int) $session->attemptid, $reason, $now - self::NOTIFY_COOLDOWN]
        );

        $record = (object) [
            'sessionid' => (int) $session->id,
            'userid' => (int) $session->userid,
            'courseid' => (int) $session->courseid,
            'quizid' => (int) $session->quizid,
            'attemptid' => (int) $session->attemptid,
            'reason' => $reason,
            'detail' => json_encode($detail, JSON_UNESCAPED_UNICODE),
            'snapshotid' => $snapshotid,
            'evidencepath' => '',
            'status' => $status,
            'releasedby' => 0,
            'releasenote' => '',
            'timereleased' => 0,
            'timecreated' => $now,
        ];
        $record->id = $DB->insert_record('local_moodle_proctor_violation', $record);

        // Keep the evidence outside the snapshot folder so retention cleanup never removes it.
        $storage = new storage_manager();
        if ($evidence !== '' && $storage->is_ready()) {
            $path = 'violations/' . (int) $session->courseid . '/' . (int) $session->attemptid
                . '/violation_' . $record->id . '.jpg';
            if ($storage->save_file($path, $evidence)) {
                $record->evidencepath = $path;
                $DB->set_field('local_moodle_proctor_violation', 'evidencepath', $path, ['id' => $record->id]);
            }
        }

        (new incident_logger())->log(
            (int) $session->id,
            'integrity_violation',
            incident_logger::SEVERITY_CRITICAL,
            json_encode(['violationid' => (int) $record->id, 'reason' => $reason] + $detail, JSON_UNESCAPED_UNICODE)
        );

        if (!$alreadyblocked && !$recent && !empty(local_moodle_proctor_get_config()->notifyviolations)) {
            self::notify_violation($record);
        }
        return $record;
    }

    /**
     * Give the student another chance: release every open block of the attempt.
     *
     * @param int $attemptid
     * @param int $teacherid
     * @param string $note
     * @return int Number of released violations.
     */
    public static function release(int $attemptid, int $teacherid, string $note): int {
        global $DB;
        $open = $DB->get_records('local_moodle_proctor_violation', ['attemptid' => $attemptid, 'status' => self::STATUS_BLOCKED]);
        if (!$open) {
            return 0;
        }
        $now = time();
        foreach ($open as $v) {
            $v->status = self::STATUS_RELEASED;
            $v->releasedby = $teacherid;
            $v->releasenote = $note;
            $v->timereleased = $now;
            $DB->update_record('local_moodle_proctor_violation', $v);
        }
        $first = reset($open);
        $session = $DB->get_record('local_moodle_proctor_session', ['id' => $first->sessionid]);
        if ($session) {
            (new incident_logger())->log(
                (int) $session->id,
                'attempt_released',
                incident_logger::SEVERITY_INFO,
                json_encode(['by' => $teacherid, 'note' => $note], JSON_UNESCAPED_UNICODE)
            );
        }
        if (!empty(local_moodle_proctor_get_config()->notifyviolations)) {
            self::notify_release($first, $teacherid, $note);
        }
        return count($open);
    }

    /**
     * Localised reason label.
     *
     * @param string $reason
     * @return string
     */
    public static function reason_label(string $reason): string {
        $key = 'violation_reason_' . $reason;
        return get_string_manager()->string_exists($key, 'local_moodle_proctor')
            ? get_string($key, 'local_moodle_proctor') : $reason;
    }

    /**
     * Message shown to the student when the attempt is blocked.
     *
     * @param \stdClass $violation
     * @return string
     */
    public static function block_message(\stdClass $violation): string {
        return get_string('violation_blocked_student', 'local_moodle_proctor', self::reason_label($violation->reason));
    }

    /**
     * URL of the violation review page.
     *
     * @param \stdClass $violation
     * @return \moodle_url
     */
    public static function review_url(\stdClass $violation): \moodle_url {
        return new \moodle_url(
            '/local/moodle_proctor/violations.php',
            ['courseid' => (int) $violation->courseid, 'id' => (int) $violation->id]
        );
    }

    /**
     * Notify course staff and the student.
     *
     * @param \stdClass $violation
     */
    protected static function notify_violation(\stdClass $violation): void {
        global $DB;
        $student = $DB->get_record('user', ['id' => $violation->userid]);
        $quiz = $DB->get_record('quiz', ['id' => $violation->quizid], 'id, name');
        $course = $DB->get_record('course', ['id' => $violation->courseid], 'id, fullname, shortname');
        if (!$student || !$course) {
            return;
        }
        $a = (object) [
            'student' => fullname($student),
            'quiz' => $quiz ? format_string($quiz->name) : '',
            'course' => format_string($course->fullname),
            'reason' => self::reason_label($violation->reason),
            'time' => userdate((int) $violation->timecreated),
            'url' => self::review_url($violation)->out(false),
            'action' => get_string((int) $violation->status === self::STATUS_BLOCKED
                ? 'violation_action_blocked' : 'violation_action_recorded', 'local_moodle_proctor'),
        ];

        $context = \context_course::instance((int) $course->id);
        $staff = get_users_by_capability($context, 'local/moodle_proctor:receiveviolations', 'u.*');
        foreach ($staff as $teacher) {
            if ((int) $teacher->id === (int) $student->id) {
                continue;
            }
            self::send(
                'violation',
                $teacher,
                (int) $course->id,
                get_string('violation_msg_subject', 'local_moodle_proctor', $a),
                get_string('violation_msg_body', 'local_moodle_proctor', $a),
                self::review_url($violation),
                get_string('violation_review', 'local_moodle_proctor')
            );
        }

        $studentkey = (int) $violation->status === self::STATUS_BLOCKED ? 'violation_msg_student_blocked' : 'violation_msg_student';
        self::send(
            'violationstudent',
            $student,
            (int) $course->id,
            get_string('violation_msg_student_subject', 'local_moodle_proctor', $a),
            get_string($studentkey, 'local_moodle_proctor', $a),
            new \moodle_url('/course/view.php', ['id' => (int) $course->id]),
            $a->course
        );
    }

    /**
     * Tell the student the attempt was released.
     *
     * @param \stdClass $violation
     * @param int $teacherid
     * @param string $note
     */
    protected static function notify_release(\stdClass $violation, int $teacherid, string $note): void {
        global $DB;
        $student = $DB->get_record('user', ['id' => $violation->userid]);
        $teacher = $DB->get_record('user', ['id' => $teacherid]);
        $quiz = $DB->get_record('quiz', ['id' => $violation->quizid], 'id, name');
        if (!$student) {
            return;
        }
        $cm = $quiz ? get_coursemodule_from_instance('quiz', $quiz->id, (int) $violation->courseid) : null;
        $url = $cm ? new \moodle_url('/mod/quiz/view.php', ['id' => $cm->id])
            : new \moodle_url('/course/view.php', ['id' => (int) $violation->courseid]);
        $a = (object) [
            'quiz' => $quiz ? format_string($quiz->name) : '',
            'teacher' => $teacher ? fullname($teacher) : '',
            'note' => $note !== '' ? $note : '—',
        ];
        self::send(
            'attemptreleased',
            $student,
            (int) $violation->courseid,
            get_string('violation_release_subject', 'local_moodle_proctor', $a),
            get_string('violation_release_body', 'local_moodle_proctor', $a),
            $url,
            $a->quiz
        );
    }

    /**
     * Send a notification message.
     *
     * @param string $provider
     * @param \stdClass $to
     * @param int $courseid
     * @param string $subject
     * @param string $body Plain text.
     * @param \moodle_url $url
     * @param string $urlname
     */
    protected static function send(
        string $provider,
        \stdClass $to,
        int $courseid,
        string $subject,
        string $body,
        \moodle_url $url,
        string $urlname
    ): void {
        $message = new \core\message\message();
        $message->component = 'local_moodle_proctor';
        $message->name = $provider;
        $message->userfrom = \core_user::get_noreply_user();
        $message->userto = $to;
        $message->subject = $subject;
        $message->fullmessage = $body . "\n\n" . $url->out(false);
        $message->fullmessageformat = FORMAT_PLAIN;
        $message->fullmessagehtml = nl2br(s($body)) . '<p>' . \html_writer::link($url, s($urlname)) . '</p>';
        $message->smallmessage = $subject;
        $message->notification = 1;
        $message->contexturl = $url->out(false);
        $message->contexturlname = $urlname;
        $message->courseid = $courseid;
        try {
            message_send($message);
        } catch (\Throwable $e) {
            debugging('local_moodle_proctor: could not send ' . $provider . ' message: ' . $e->getMessage(), DEBUG_DEVELOPER);
        }
    }
}
