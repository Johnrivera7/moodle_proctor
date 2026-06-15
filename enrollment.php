<?php
require_once(__DIR__ . '/../../config.php');
require_once($CFG->libdir . '/adminlib.php');

use local_moodle_proctor\enrollment_manager;
use local_moodle_proctor\storage_manager;

require_login();

$courseid = optional_param('courseid', 0, PARAM_INT);
$context = $courseid ? context_course::instance($courseid) : context_system::instance();
require_capability('local/moodle_proctor:enroll', $context);

if ($courseid) {
    require_course_login($courseid);
}

$PAGE->set_url(new moodle_url('/local/moodle_proctor/enrollment.php', ['courseid' => $courseid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('enrollment_title', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('enrollment_heading', 'local_moodle_proctor'));
$PAGE->requires->js_call_amd('local_moodle_proctor/enrollment', 'init');

$config = local_moodle_proctor_get_config();
$manager = new enrollment_manager();
$existing = $manager->get($USER->id, $courseid);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && confirm_sesskey()) {
    $consent = optional_param('consent', 0, PARAM_INT);
    $photo = optional_param('photo', '', PARAM_RAW);

    if (!$consent) {
        redirect($PAGE->url, get_string('enrollment_pending', 'local_moodle_proctor'), null, \core\output\notification::NOTIFY_ERROR);
    }

    $binary = null;
    if ($photo !== '') {
        $binary = base64_decode(preg_replace('#^data:image/\w+;base64,#', '', $photo));
    }

    $storage = new storage_manager();
    if (!$storage->is_ready()) {
        throw new moodle_exception('storage_notready', 'local_moodle_proctor');
    }

    $manager->save($USER->id, $courseid, true, $binary);
    redirect($PAGE->url, get_string('enrollment_success', 'local_moodle_proctor'), null, \core\output\notification::NOTIFY_SUCCESS);
}

echo $OUTPUT->header();

if ($existing && $manager->is_complete($USER->id, $courseid)) {
    echo $OUTPUT->notification(get_string('enrollment_complete', 'local_moodle_proctor'), 'success');
}

echo $OUTPUT->box(format_text($config->consenttext ?: get_string('settings_consenttext_default', 'local_moodle_proctor'), FORMAT_HTML));

echo html_writer::start_tag('form', ['method' => 'post', 'id' => 'proctor-enrollment-form']);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'photo', 'id' => 'proctor-photo-data', 'value' => '']);

echo html_writer::start_div('proctor-enrollment-video mb-3');
echo html_writer::tag('video', '', ['id' => 'proctor-enrollment-video', 'autoplay' => 'autoplay', 'playsinline' => 'playsinline', 'width' => '320', 'height' => '240']);
echo html_writer::end_div();

echo html_writer::tag('button', get_string('enrollment_capture', 'local_moodle_proctor'), [
    'type' => 'button',
    'class' => 'btn btn-secondary mb-3',
    'id' => 'proctor-capture-btn',
]);

echo html_writer::start_div('form-check mb-3');
echo html_writer::empty_tag('input', [
    'type' => 'checkbox',
    'class' => 'form-check-input',
    'name' => 'consent',
    'id' => 'proctor-consent',
    'value' => '1',
]);
echo html_writer::tag('label', get_string('enrollment_consent', 'local_moodle_proctor'), [
    'class' => 'form-check-label',
    'for' => 'proctor-consent',
]);
echo html_writer::end_div();

echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'btn btn-primary',
    'value' => get_string('enrollment_submit', 'local_moodle_proctor'),
]);
echo html_writer::end_tag('form');

echo $OUTPUT->footer();
