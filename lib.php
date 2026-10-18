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

use local_moodle_proctor\enrollment_manager;
use local_moodle_proctor\incident_logger;
use local_moodle_proctor\session_manager;
use local_moodle_proctor\storage_manager;

/**
 * Returns plugin config with defaults.
 *
 * @return stdClass
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
/**
 * Default storage path template for single-server installs (under Moodle dataroot).
 *
 * @return string
 */
function local_moodle_proctor_default_storage_template(): string {
    return '{dataroot}/proctor';
}

/**
 * Reads the configured storage template from plugin config (unresolved).
 *
 * @return string
 */
function local_moodle_proctor_get_storage_template(): string {
    $template = get_config('local_moodle_proctor', 'storagepath');
    if ($template === false || $template === null || $template === '') {
        return local_moodle_proctor_default_storage_template();
    }
    return (string) $template;
}

/**
 * Resolve the storage path template into an absolute path.
 *
 * Replaces the {dataroot}, {moodlehost} and {wwwroot} placeholders.
 *
 * @param string|null $template Path template, or null to use the configured one.
 * @return string
 */
function local_moodle_proctor_resolve_storage_path(?string $template = null): string {
    global $CFG;

    if ($template === null) {
        $template = local_moodle_proctor_get_storage_template();
    }
    if ($template === '') {
        $template = local_moodle_proctor_default_storage_template();
    }

    $dataroot = rtrim((string) $CFG->dataroot, '/\\');
    $host = parse_url($CFG->wwwroot, PHP_URL_HOST);
    $hostslug = preg_replace('/[^a-zA-Z0-9.-]+/', '_', strtolower((string) $host));
    $hostslug = trim($hostslug, '_');
    if ($hostslug === '') {
        $hostslug = 'default';
    }

    $wwwrootslug = preg_replace('/[^a-zA-Z0-9]+/', '_', strtolower(preg_replace('#^https?://#', '', $CFG->wwwroot)));
    $wwwrootslug = trim($wwwrootslug, '_');

    return str_replace(
        ['{dataroot}', '{moodlehost}', '{wwwroot}'],
        [$dataroot, $hostslug, $wwwrootslug ?: $hostslug],
        $template
    );
}

/**
 * Get the plugin configuration merged with default values.
 *
 * @return stdClass
 */
function local_moodle_proctor_get_config(): stdClass {
    $defaults = (object) [
        'storagepath' => '{dataroot}/proctor',
        'camshotinterval' => 300,
        'facecheckinterval' => 30,
        'camshotwidth' => 640,
        'camshotheight' => 480,
        'enablefaceanalysis' => 1,
        'enableextension' => 0,
        'extensionstoreurl' => '',
        'extensioncrxurl' => '',
        'retentiondays' => 90,
        'consenttext' => '',
        'pythonenabled' => 1,
        'embeddedpython' => 1,
        'immediateanalysis' => 1,
        'enablelivealerts' => 1,
        'alertadminqueue' => 1,
        'queuestaleminutes' => 15,
        'queuealertcooldown' => 3600,
        'alertemail' => '',
        'pythontimeout' => 120,
        'requireenrollment' => 1,
        'facematchthreshold' => 36,
        'quizreference' => 'face',
        'violationaction' => 'block',
        'nofacetolerance' => 2,
        'notifyviolations' => 1,
        'enrollmentvalidity' => 0,
        'facematchprovider' => 'local',
        'awsaccesskey' => '',
        'awssecretkey' => '',
        'awsregion' => 'us-east-1',
        'rekognitionthreshold' => 80,
        'requirequizidentity' => 1,
        'blockquizidentity' => 0,
        'rekognitionmonthlylimit' => 1000,
        'rekognitionalertpercent' => 90,
        'rekognitionalertenabled' => 1,
        'rekognitionkeeplogimages' => 1,
        'rekognitionexcludetests' => 0,
        'createrutfield' => 1,
        'requirerutprofile' => 1,
        'comparerutprofile' => 1,
        'syncrutfromid' => 1,
        'rutprofileshortname' => 'rut',
        'idocrdebug' => 0,
        'blockexpiredid' => 1,
        'enablegooglevision' => 0,
        'googlevisionapikey' => '',
        'googlevisionregion' => '',
        'googlevisionmonthlylimit' => 1000,
        'googlevisionalertpercent' => 90,
        'googlevisionalertenabled' => 1,
        'googlevisionkeeplogimages' => 1,
        'googlevisionexcludetests' => 0,
        'googlevisioncountping' => 0,
        'workerconfigpath' => '/var/lib/moodle_proctor/worker.json',
    ];
    $plugin = 'local_moodle_proctor';
    foreach ($defaults as $key => $default) {
        $value = get_config($plugin, $key);
        if ($value !== false && $value !== null && $value !== '') {
            $defaults->$key = $value;
        }
    }
    $defaults->storagepath = local_moodle_proctor_resolve_storage_path((string) $defaults->storagepath);
    return $defaults;
}

/**
 * Check if local plugin is configured.
 *
 * @return bool
 */
function local_moodle_proctor_is_configured(): bool {
    return local_moodle_proctor_storage()->is_ready();
}

/**
 * Whether the user must complete proctoring enrollment for this course.
 *
 * Applies to enrolled users with the student role (including admins who are also students).
 *
 * @param int $userid
 * @param int $courseid
 * @return bool
 */
function local_moodle_proctor_user_requires_enrollment(int $userid, int $courseid): bool {
    global $DB;

    $config = local_moodle_proctor_get_config();
    if (empty($config->requireenrollment) || $courseid <= 0 || $userid <= 0) {
        return false;
    }

    $context = context_course::instance($courseid);
    if (!is_enrolled($context, $userid)) {
        return false;
    }

    $studentroleid = (int) $DB->get_field('role', 'id', ['shortname' => 'student']);
    if (!$studentroleid) {
        return is_enrolled($context, $userid);
    }

    $roles = get_user_roles($context, $userid, false);
    foreach ($roles as $role) {
        if ((int) $role->roleid === $studentroleid) {
            return true;
        }
    }

    return false;
}

/**
 * Enrollment page URL with optional return URL.
 *
 * @param int $courseid
 * @param moodle_url|null $returnurl
 * @return moodle_url
 */
function local_moodle_proctor_enrollment_url(int $courseid, ?moodle_url $returnurl = null): moodle_url {
    $params = ['courseid' => $courseid];
    if ($returnurl !== null) {
        $params['returnurl'] = $returnurl->out(false);
    }
    return new moodle_url('/local/moodle_proctor/enrollment.php', $params);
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
    if ($context->contextlevel === CONTEXT_MODULE) {
        local_moodle_proctor_extend_quiz_navigation($settingsnav, $context);
        return;
    }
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
    $enrollurl = new moodle_url('/local/moodle_proctor/enrollments.php', ['courseid' => $context->instanceid]);
    $coursenode->add(
        get_string('enrollments_menu', 'local_moodle_proctor'),
        $enrollurl,
        navigation_node::TYPE_SETTING,
        null,
        'local_moodle_proctor_enrollments'
    );
}

/**
 * "Supervisión" tab in a proctored quiz (secondary navigation), for staff: the quiz's
 * integrity violations, with the number of blocked attempts.
 *
 * @param settings_navigation $settingsnav
 * @param context $context Module context.
 */
function local_moodle_proctor_extend_quiz_navigation(settings_navigation $settingsnav, context $context): void {
    global $DB;
    $page = $settingsnav->get_page();
    // The moodle_page::$cm is a magic property: empty() on it is always true, so read it first.
    $cm = $page->cm;
    if (!$cm || $cm->modname !== 'quiz' || !has_capability('local/moodle_proctor:viewreports', $context)) {
        return;
    }
    $quizid = (int) $cm->instance;
    $dbman = $DB->get_manager();
    if (
        !$dbman->table_exists('quizaccess_moodle_proctor')
            || !$DB->record_exists('quizaccess_moodle_proctor', ['quizid' => $quizid, 'proctoringrequired' => 1])
    ) {
        return;
    }
    $modulenode = $settingsnav->find('modulesettings', navigation_node::TYPE_SETTING);
    if (!$modulenode) {
        return;
    }
    $blocked = $DB->count_records_sql(
        'SELECT COUNT(DISTINCT attemptid) FROM {local_moodle_proctor_violation} WHERE quizid = ? AND status = ?',
        [$quizid, \local_moodle_proctor\violation_manager::STATUS_BLOCKED]
    );
    $text = get_string('quiz_tab', 'local_moodle_proctor')
        . ($blocked ? ' (' . get_string('quiz_tab_blocked', 'local_moodle_proctor', $blocked) . ')' : '');
    $url = new moodle_url('/local/moodle_proctor/violations.php', ['courseid' => (int) $page->course->id, 'quizid' => $quizid]);
    $modulenode->add($text, $url, navigation_node::TYPE_SETTING, null, 'local_moodle_proctor_violations');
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

/**
 * Tarjeta de autor para páginas de configuración admin.
 *
 * @param admin_settingpage $settings
 * @param string $component Frankenstyle del plugin
 * @param string $repourl URL del repositorio GitHub del plugin
 */
function local_moodle_proctor_add_author_settings(admin_settingpage $settings, string $component, string $repourl): void {
    $settings->add(new admin_setting_description(
        $component . '/author',
        get_string('settings_author_heading', 'local_moodle_proctor'),
        get_string('settings_author_html', 'local_moodle_proctor', (object) [
            'name' => 'John Rivera',
            'email' => 'johnriveragonzalez7@gmail.com',
            'github' => 'https://github.com/Johnrivera7',
            'repo' => $repourl,
        ])
    ));
}
