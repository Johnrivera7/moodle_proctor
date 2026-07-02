<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Web service definitions.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
$functions = [
    'local_moodle_proctor_upload_snapshot' => [
        'classname' => 'local_moodle_proctor\external\upload_snapshot',
        'methodname' => 'execute',
        'classpath' => '',
        'description' => 'Upload a webcam snapshot during a proctored quiz attempt.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'local_moodle_proctor_log_incident' => [
        'classname' => 'local_moodle_proctor\external\log_incident',
        'methodname' => 'execute',
        'classpath' => '',
        'description' => 'Log a proctoring incident (tab switch, focus loss, etc.).',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'local_moodle_proctor_heartbeat' => [
        'classname' => 'local_moodle_proctor\external\heartbeat',
        'methodname' => 'execute',
        'classpath' => '',
        'description' => 'Session heartbeat during proctored attempt.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'local_moodle_proctor_extension_ping' => [
        'classname' => 'local_moodle_proctor\external\extension_ping',
        'methodname' => 'execute',
        'classpath' => '',
        'description' => 'Browser extension connectivity ping.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'mod/quiz:attempt',
    ],
    'local_moodle_proctor_submit_identity' => [
        'classname' => 'local_moodle_proctor\external\submit_identity',
        'methodname' => 'execute',
        'classpath' => '',
        'description' => 'Submit identity verification enrollment.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/moodle_proctor:enroll',
    ],
    'local_moodle_proctor_parse_id_card' => [
        'classname' => 'local_moodle_proctor\external\parse_id_card',
        'methodname' => 'execute',
        'classpath' => '',
        'description' => 'Server-side OCR of a Chilean ID card still capture during enrollment.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/moodle_proctor:enroll',
    ],
    'local_moodle_proctor_sandbox_capture' => [
        'classname' => 'local_moodle_proctor\external\sandbox_capture',
        'methodname' => 'execute',
        'classpath' => '',
        'description' => 'Admin sandbox: analyze webcam capture without quiz.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/moodle_proctor:manage',
    ],
    'local_moodle_proctor_test_vision_ocr' => [
        'classname' => 'local_moodle_proctor\external\test_vision_ocr',
        'methodname' => 'execute',
        'classpath' => '',
        'description' => 'Admin: test Google Vision OCR with base64 image.',
        'type' => 'write',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/moodle_proctor:manage',
    ],
    'local_moodle_proctor_compare_faces' => [
        'classname' => 'local_moodle_proctor\external\compare_faces',
        'methodname' => 'execute',
        'classpath' => '',
        'description' => 'Compare ID card face with live selfie via Amazon Rekognition.',
        'type' => 'read',
        'ajax' => true,
        'loginrequired' => true,
        'capabilities' => 'local/moodle_proctor:enroll',
    ],
];
