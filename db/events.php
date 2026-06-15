<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Event observers.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
$observers = [
    [
        'eventname' => '\mod_quiz\event\attempt_submitted',
        'callback' => '\local_moodle_proctor\observer::attempt_submitted',
    ],
];
