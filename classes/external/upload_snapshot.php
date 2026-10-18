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

use context_module;
use external_api;
use external_function_parameters;
use external_single_structure;
use external_value;
use local_moodle_proctor\analysis_processor;
use local_moodle_proctor\session_manager;
use local_moodle_proctor\storage_manager;

/**
 * Upload webcam snapshot webservice.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class upload_snapshot extends external_api {
    /**
     * Describes the parameters for upload_snapshot.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
            'image' => new external_value(PARAM_RAW, 'Base64 JPEG image'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
            'purpose' => new external_value(
                PARAM_ALPHA,
                'identity = faces + identity check; faces = local face count only (free)',
                VALUE_DEFAULT,
                'identity'
            ),
        ]);
    }

    /**
     * Stores a webcam snapshot for a quiz attempt.
     *
     * @param int $attemptid
     * @param string $image
     * @param int $cmid
     * @param string $purpose
     * @return array
     */
    public static function execute(int $attemptid, string $image, int $cmid, string $purpose = 'identity'): array {
        global $DB, $USER;

        self::validate_parameters(self::execute_parameters(), [
            'attemptid' => $attemptid,
            'image' => $image,
            'cmid' => $cmid,
            'purpose' => $purpose,
        ]);
        $facesonly = $purpose === 'faces';

        // Cost guard: never run the (possibly paid) identity check more often than configured for
        // this attempt, whatever the browser asks; page reloads would otherwise re-check every page.
        global $SESSION;
        $interval = max(10, (int) local_moodle_proctor_get_config()->camshotinterval);
        $lastidentity = (int) ($SESSION->local_moodle_proctor_lastidentity[$attemptid] ?? 0);
        if (!$facesonly && $lastidentity > 0 && time() - $lastidentity < $interval * 0.8) {
            $facesonly = true;
        }

        $context = context_module::instance($cmid);
        self::validate_context($context);
        require_capability('mod/quiz:attempt', $context);

        $attempt = $DB->get_record('quiz_attempts', ['id' => $attemptid, 'userid' => $USER->id], '*', MUST_EXIST);
        $quiz = $DB->get_record('quiz', ['id' => $attempt->quiz], '*', MUST_EXIST);
        $cm = get_coursemodule_from_id('quiz', $cmid, 0, false, MUST_EXIST);

        $storage = new storage_manager();
        if (!$storage->is_ready()) {
            throw new \moodle_exception('storage_notready', 'local_moodle_proctor');
        }

        $sessions = new session_manager();
        $session = $sessions->start((int) $USER->id, (int) $cm->course, (int) $quiz->id, $attemptid);

        // Blocked attempts are not analysed again (no extra paid calls) until a teacher releases them.
        $block = \local_moodle_proctor\violation_manager::get_block($attemptid);
        if ($block) {
            return array_merge([
                'success' => true,
                'sessionid' => (int) $session->id,
                'snapshotid' => 0,
                'sequence' => 0,
            ], \local_moodle_proctor\proctor_monitor::blocked_status($block));
        }

        // The frequent "more than one person" check only runs on the free local engine.
        if ($facesonly && !\local_moodle_proctor\face_matcher::local_available()) {
            return array_merge(
                [
                'success' => true,
                'sessionid' => (int) $session->id,
                'snapshotid' => 0,
                'sequence' => 0,
                ],
                \local_moodle_proctor\analysis_processor::empty_alert_response(),
                \local_moodle_proctor\proctor_monitor::empty_status()
            );
        }

        $sequence = $sessions->next_sequence((int) $session->id);

        $binary = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $image));
        if ($binary === false || strlen($binary) < 100) {
            throw new \invalid_parameter_exception('Invalid image data');
        }

        $relpath = $storage->snapshot_path((int) $cm->course, (int) $quiz->id, $attemptid, $sequence);
        if (!$storage->save_file($relpath, $binary)) {
            throw new \moodle_exception('storage_writefailed', 'local_moodle_proctor');
        }

        // Capture and identity check happen in this same request when an engine is available.
        $now = \local_moodle_proctor\proctor_monitor::can_analyse_now();
        $snap = $sessions->add_snapshot((int) $session->id, $relpath, $sequence, !$now);

        if ($now) {
            $alert = \local_moodle_proctor\proctor_monitor::analyse($session, $snap, $binary, $facesonly);
            if (!$facesonly) {
                $SESSION->local_moodle_proctor_lastidentity[$attemptid] = time();
            }
        } else {
            $alert = analysis_processor::process_snapshot_immediate($snap, $storage)
                + \local_moodle_proctor\proctor_monitor::empty_status();
        }

        return array_merge([
            'success' => true,
            'sessionid' => (int) $session->id,
            'snapshotid' => (int) $snap->id,
            'sequence' => $sequence,
        ], $alert);
    }

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(array_merge([
            'success' => new external_value(PARAM_BOOL, 'Success'),
            'sessionid' => new external_value(PARAM_INT, 'Session id'),
            'snapshotid' => new external_value(PARAM_INT, 'Snapshot id'),
            'sequence' => new external_value(PARAM_INT, 'Sequence'),
        ], self::alert_return_structure()));
    }

    /**
     * Shared live-alert return fields.
     *
     * @return array
     */
    public static function alert_return_structure(): array {
        return [
            'livealert' => new external_value(PARAM_BOOL, 'Show live alert to student'),
            'alerttype' => new external_value(PARAM_ALPHAEXT, 'Alert type'),
            'alertseverity' => new external_value(PARAM_ALPHA, 'Alert severity'),
            'alertmessage' => new external_value(PARAM_TEXT, 'Alert message'),
            'facecount' => new external_value(PARAM_INT, 'Detected face count'),
            'imagewidth' => new external_value(PARAM_INT, 'Analysis image width'),
            'imageheight' => new external_value(PARAM_INT, 'Analysis image height'),
            'facesjson' => new external_value(PARAM_RAW, 'JSON array of face bounding boxes'),
            'identitychecked' => new external_value(PARAM_BOOL, 'Identity compared with the enrolled face', VALUE_OPTIONAL),
            'identitymatched' => new external_value(PARAM_BOOL, 'Same person as enrolled', VALUE_OPTIONAL),
            'similarity' => new external_value(PARAM_FLOAT, 'Similarity 0-100 with the enrolled face', VALUE_OPTIONAL),
            'blocked' => new external_value(PARAM_BOOL, 'Attempt blocked by an integrity violation', VALUE_OPTIONAL),
            'blockmessage' => new external_value(PARAM_TEXT, 'Message for the student when blocked', VALUE_OPTIONAL),
        ];
    }
}
