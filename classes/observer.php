<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

/**
 * Event observer callbacks.
 */
class observer {

    /**
     * @param \mod_quiz\event\attempt_submitted $event
     */
    public static function attempt_submitted(\mod_quiz\event\attempt_submitted $event): void {
        session_manager::finish_by_attempt((int) $event->objectid);
    }
}
