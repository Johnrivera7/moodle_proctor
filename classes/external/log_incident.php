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
use local_moodle_proctor\incident_logger;
use local_moodle_proctor\session_manager;

/**
 * Log incident webservice.
 */
class log_incident extends external_api {

    /**
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'sessionid' => new external_value(PARAM_INT, 'Session id'),
            'type' => new external_value(PARAM_ALPHANUMEXT, 'Incident type'),
            'severity' => new external_value(PARAM_ALPHA, 'Severity', VALUE_DEFAULT, 'warning'),
            'detail' => new external_value(PARAM_TEXT, 'Detail', VALUE_DEFAULT, ''),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    /**
     * @param int $sessionid
     * @param string $type
     * @param string $severity
     * @param string $detail
     * @param int $cmid
     * @return array
     */
    public static function execute(int $sessionid, string $type, string $severity, string $detail, int $cmid): array {
        global $USER;

        self::validate_parameters(self::execute_parameters(), compact('sessionid', 'type', 'severity', 'detail', 'cmid'));

        $context = context_module::instance($cmid);
        self::validate_context($context);
        require_capability('mod/quiz:attempt', $context);

        $session = session_manager::get_by_id($sessionid);
        if (!$session || (int) $session->userid !== (int) $USER->id) {
            throw new \moodle_exception('invalidsession', 'local_moodle_proctor');
        }

        // Every type the quiz page and the browser extension report.
        $allowed = [
            'tab_hidden', 'focus_lost', 'camera_off', 'copy_attempt', 'paste_attempt', 'extension_lost',
            'fullscreen_exit', 'screen_share_stopped', 'multiple_displays', 'audio_detected',
            'keyboard_shortcut', 'ai_tool', 'browser_left',
        ];
        if (!in_array($type, $allowed, true)) {
            $type = 'unknown';
        }

        $allowedseverity = [
            incident_logger::SEVERITY_INFO,
            incident_logger::SEVERITY_WARNING,
            incident_logger::SEVERITY_CRITICAL,
        ];
        if (!in_array($severity, $allowedseverity, true)) {
            $severity = incident_logger::SEVERITY_WARNING;
        }

        // A blocked attempt stays blocked; nothing more to evaluate.
        $block = \local_moodle_proctor\violation_manager::get_block((int) $session->attemptid);
        if ($block) {
            return array_merge(['success' => true, 'incidentid' => 0],
                \local_moodle_proctor\proctor_monitor::blocked_status($block));
        }

        $logger = new incident_logger();
        $record = $logger->log($sessionid, $type, $severity, $detail);

        $alert = analysis_processor::build_live_alert_for_incident($type)
            + \local_moodle_proctor\proctor_monitor::empty_status();

        // The quiz's rules decide whether this (repeated) incident notifies or blocks.
        $violation = \local_moodle_proctor\quiz_rules::evaluate_incident($session, $type, $severity);
        if ($violation && \local_moodle_proctor\violation_manager::get_block((int) $session->attemptid)) {
            $alert['blocked'] = true;
            $alert['blockmessage'] = \local_moodle_proctor\violation_manager::block_message($violation);
        }

        return array_merge([
            'success' => true,
            'incidentid' => (int) $record->id,
        ], $alert);
    }

    /**
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure(array_merge([
            'success' => new external_value(PARAM_BOOL, 'Success'),
            'incidentid' => new external_value(PARAM_INT, 'Incident id'),
        ], upload_snapshot::alert_return_structure()));
    }
}
