<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

$courseid = optional_param('courseid', 0, PARAM_INT);
$context = $courseid ? context_course::instance($courseid) : context_system::instance();

if ($courseid) {
    require_course_login($courseid);
} else {
    require_capability('local/moodle_proctor:enroll', $context);
}

$config = local_moodle_proctor_get_config();
$storeurl = trim((string) ($config->extensionstoreurl ?? ''));
$crxurl = trim((string) ($config->extensioncrxurl ?? ''));
$githubzip = 'https://github.com/Johnrivera7/moodle_proctor_extension/archive/refs/heads/MOODLE_53.zip';

$PAGE->set_url(new moodle_url('/local/moodle_proctor/extension_install.php', ['courseid' => $courseid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('extension_install_title', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('extension_install_heading', 'local_moodle_proctor'));
$PAGE->requires->js_call_amd('local_moodle_proctor/extension_install', 'init');

$data = (object) [
    'hasstoreurl' => !empty($storeurl),
    'storeurl' => $storeurl,
    'hascrxurl' => !empty($crxurl),
    'crxurl' => $crxurl,
    'githubzip' => $githubzip,
    'courseid' => $courseid,
    'backurl' => $courseid
        ? (new moodle_url('/course/view.php', ['id' => $courseid]))->out(false)
        : (new moodle_url('/'))->out(false),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_moodle_proctor/extension_install', $data);
echo $OUTPUT->footer();
