<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera <https://github.com/Johnrivera7>
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

defined('MOODLE_INTERNAL') || die();

use local_moodle_proctor\enrollment_manager;
use local_moodle_proctor\incident_logger;
use local_moodle_proctor\session_manager;
use local_moodle_proctor\storage_manager;

/**
 * Returns plugin config with defaults.
 *
 * @return stdClass
 */
function local_moodle_proctor_get_config(): stdClass {
    $defaults = (object) [
        'storagepath' => '',
        'camshotinterval' => 30,
        'camshotwidth' => 640,
        'camshotheight' => 480,
        'enablefaceanalysis' => 1,
        'enableextension' => 0,
        'extensionstoreurl' => '',
        'extensioncrxurl' => '',
        'retentiondays' => 90,
        'consenttext' => '',
        'pythonenabled' => 0,
        'requireenrollment' => 1,
    ];
    $plugin = 'local_moodle_proctor';
    foreach ($defaults as $key => $default) {
        $value = get_config($plugin, $key);
        if ($value !== false && $value !== null && $value !== '') {
            $defaults->$key = $value;
        }
    }
    return $defaults;
}

/**
 * Check if local plugin is configured.
 *
 * @return bool
 */
function local_moodle_proctor_is_configured(): bool {
    $config = local_moodle_proctor_get_config();
    return !empty($config->storagepath) && is_dir($config->storagepath) && is_writable($config->storagepath);
}

/**
 * File serving callback for proctoring evidence.
 *
 * @param stdClass $course
 * @param stdClass $cm
 * @param context $context
 * @param string $filearea
 * @param array $args
 * @param bool $forcedownload
 * @param array $options
 * @return bool
 */
function local_moodle_proctor_pluginfile($course, $cm, $context, $filearea, $args, $forcedownload, array $options = []) {
    global $USER;

    if ($context->contextlevel !== CONTEXT_SYSTEM && $context->contextlevel !== CONTEXT_COURSE) {
        return false;
    }

    $allowedareas = ['enrollment', 'snapshot'];
    if (!in_array($filearea, $allowedareas, true)) {
        return false;
    }

    require_login($course, false);

    if ($filearea === 'enrollment') {
        $userid = (int) array_shift($args);
        if ($userid !== (int) $USER->id && !has_capability('local/moodle_proctor:viewreports', $context)) {
            return false;
        }
    } else if ($filearea === 'snapshot') {
        if (!has_capability('local/moodle_proctor:viewreports', $context)) {
            $sessionid = (int) array_shift($args);
            $session = session_manager::get_by_id($sessionid);
            if (!$session || (int) $session->userid !== (int) $USER->id) {
                return false;
            }
            array_unshift($args, $sessionid);
        }
    }

    $filename = array_pop($args);
    $filepath = $args ? '/' . implode('/', $args) . '/' : '/';

    $fs = get_file_storage();
    $file = $fs->get_file($context->id, 'local_moodle_proctor', $filearea, 0, $filepath, $filename);
    if (!$file) {
        return false;
    }

    send_stored_file($file, 0, 0, $forcedownload, $options);
}

/**
 * Extend settings navigation with proctoring reports.
 *
 * @param settings_navigation $settingsnav
 * @param context $context
 */
function local_moodle_proctor_extend_settings_navigation(settings_navigation $settingsnav, $context) {
    if ($context->contextlevel !== CONTEXT_COURSE) {
        return;
    }
    if (!has_capability('local/moodle_proctor:viewreports', $context)) {
        return;
    }
    $coursenode = $settingsnav->find('courseadmin', navigation_node::TYPE_CONTAINER);
    if (!$coursenode) {
        return;
    }
    $url = new moodle_url('/local/moodle_proctor/reports.php', ['courseid' => $context->instanceid]);
    $coursenode->add(
        get_string('reportsmenu', 'local_moodle_proctor'),
        $url,
        navigation_node::TYPE_SETTING,
        null,
        'local_moodle_proctor_reports'
    );
}

/**
 * Get storage manager instance.
 *
 * @return storage_manager
 */
function local_moodle_proctor_storage(): storage_manager {
    return new storage_manager();
}

/**
 * Get enrollment manager instance.
 *
 * @return enrollment_manager
 */
function local_moodle_proctor_enrollment(): enrollment_manager {
    return new enrollment_manager();
}

/**
 * Get session manager instance.
 *
 * @return session_manager
 */
function local_moodle_proctor_session(): session_manager {
    return new session_manager();
}

/**
 * Get incident logger instance.
 *
 * @return incident_logger
 */
function local_moodle_proctor_incidents(): incident_logger {
    return new incident_logger();
}
