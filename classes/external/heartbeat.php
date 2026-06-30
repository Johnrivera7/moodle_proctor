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
use local_moodle_proctor\session_manager;

/**
 * Session heartbeat webservice.
 */
class heartbeat extends external_api {

    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'sessionid' => new external_value(PARAM_INT, 'Session id'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    public static function execute(int $sessionid, int $cmid): array {
        global $USER;

        self::validate_parameters(self::execute_parameters(), compact('sessionid', 'cmid'));

        $context = context_module::instance($cmid);
        self::validate_context($context);
        require_capability('mod/quiz:attempt', $context);

        $session = session_manager::get_by_id($sessionid);
        if (!$session || (int) $session->userid !== (int) $USER->id) {
            throw new \moodle_exception('invalidsession', 'local_moodle_proctor');
        }

        (new session_manager())->touch_heartbeat($sessionid);

        return ['success' => true, 'time' => time()];
    }

    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Success'),
            'time' => new external_value(PARAM_INT, 'Server time'),
        ]);
    }
}
