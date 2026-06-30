<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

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
 */
class upload_snapshot extends external_api {

    /**
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'attemptid' => new external_value(PARAM_INT, 'Quiz attempt id'),
            'image' => new external_value(PARAM_RAW, 'Base64 JPEG image'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    /**
     * @param int $attemptid
     * @param string $image
     * @param int $cmid
     * @return array
     */
    public static function execute(int $attemptid, string $image, int $cmid): array {
        global $DB, $USER;

        self::validate_parameters(self::execute_parameters(), [
            'attemptid' => $attemptid,
            'image' => $image,
            'cmid' => $cmid,
        ]);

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
        $sequence = $sessions->next_sequence((int) $session->id);

        $binary = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $image));
        if ($binary === false || strlen($binary) < 100) {
            throw new \invalid_parameter_exception('Invalid image data');
        }

        $relpath = $storage->snapshot_path((int) $cm->course, (int) $quiz->id, $attemptid, $sequence);
        if (!$storage->save_file($relpath, $binary)) {
            throw new \moodle_exception('storage_writefailed', 'local_moodle_proctor');
        }

        $snap = $sessions->add_snapshot((int) $session->id, $relpath, $sequence);

        $alert = analysis_processor::process_snapshot_immediate($snap, $storage);

        return array_merge([
            'success' => true,
            'sessionid' => (int) $session->id,
            'snapshotid' => (int) $snap->id,
            'sequence' => $sequence,
        ], $alert);
    }

    /**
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
        ];
    }
}
