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
use local_moodle_proctor\session_manager;

/**
 * Session heartbeat webservice.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class heartbeat extends external_api {
    /**
     * Describes the parameters for heartbeat.
     *
     * @return external_function_parameters
     */
    public static function execute_parameters(): external_function_parameters {
        return new external_function_parameters([
            'sessionid' => new external_value(PARAM_INT, 'Session id'),
            'cmid' => new external_value(PARAM_INT, 'Course module id'),
        ]);
    }

    /**
     * Records a heartbeat for the given proctoring session.
     *
     * @param int $sessionid Session id.
     * @param int $cmid Course module id.
     * @return array
     */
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

    /**
     * Returns description of method result value.
     *
     * @return external_single_structure
     */
    public static function execute_returns(): external_single_structure {
        return new external_single_structure([
            'success' => new external_value(PARAM_BOOL, 'Success'),
            'time' => new external_value(PARAM_INT, 'Server time'),
        ]);
    }
}
