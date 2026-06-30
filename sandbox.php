<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();
$context = context_system::instance();
require_capability('local/moodle_proctor:manage', $context);

$courseid = optional_param('courseid', 0, PARAM_INT);

$PAGE->set_url(new moodle_url('/local/moodle_proctor/sandbox.php', ['courseid' => $courseid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('sandbox_title', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('sandbox_heading', 'local_moodle_proctor'));
$PAGE->requires->css('/local/moodle_proctor/styles/proctor_live.css');
$PAGE->requires->css('/local/moodle_proctor/styles/identity.css?v=' . (int) get_config('local_moodle_proctor', 'version'));

$config = local_moodle_proctor_get_config();
$PAGE->requires->js_call_amd('local_moodle_proctor/sandbox', 'init', [
    $courseid,
    (int) $config->camshotwidth,
    (int) $config->camshotheight,
    get_string('livealert_title', 'local_moodle_proctor'),
]);

echo $OUTPUT->header();

echo $OUTPUT->notification(get_string('sandbox_notice', 'local_moodle_proctor'), 'info');

$data = (object) [
    'courseid' => $courseid,
    'settingsurl' => (new moodle_url('/admin/settings.php', ['section' => 'local_moodle_proctor_settings']))->out(false),
    'enrollmenturl' => (new moodle_url('/local/moodle_proctor/enrollment.php', ['courseid' => $courseid]))->out(false),
];

echo $OUTPUT->render_from_template('local_moodle_proctor/sandbox', $data);

echo $OUTPUT->footer();
