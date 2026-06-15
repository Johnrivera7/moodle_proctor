<?php
require_once(__DIR__ . '/../../config.php');

require_login();

$courseid = optional_param('courseid', 0, PARAM_INT);
$context = $courseid ? context_course::instance($courseid) : context_system::instance();

if ($courseid) {
    require_course_login($courseid);
}

$config = local_moodle_proctor_get_config();

$PAGE->set_url(new moodle_url('/local/moodle_proctor/extension.php', ['courseid' => $courseid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('extension_title', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('extension_heading', 'local_moodle_proctor'));
$PAGE->requires->js_call_amd('local_moodle_proctor/extension_install', 'init', [
    !empty($config->extensionid) ? $config->extensionid : '',
]);

$storeurl = trim((string) ($config->chromewebstoreurl ?? ''));
$edgeurl = trim((string) ($config->edgestoreurl ?? ''));
$githubzip = 'https://github.com/Johnrivera7/moodle_proctor_extension/archive/refs/heads/MOODLE_45.zip';

echo $OUTPUT->header();

echo $OUTPUT->heading(get_string('extension_heading', 'local_moodle_proctor'), 2);

echo html_writer::div('', '', ['id' => 'proctor-extension-status', 'class' => 'mb-3']);

if ($storeurl) {
    echo html_writer::start_div('card mb-4');
    echo html_writer::div(get_string('extension_store_recommended', 'local_moodle_proctor'), 'card-header');
    echo html_writer::start_div('card-body');
    echo html_writer::tag('p', get_string('extension_store_desc', 'local_moodle_proctor'));
    echo html_writer::link(
        $storeurl,
        get_string('extension_install_chrome', 'local_moodle_proctor'),
        ['class' => 'btn btn-primary btn-lg me-2', 'target' => '_blank', 'rel' => 'noopener']
    );
    if ($edgeurl) {
        echo html_writer::link(
            $edgeurl,
            get_string('extension_install_edge', 'local_moodle_proctor'),
            ['class' => 'btn btn-secondary btn-lg', 'target' => '_blank', 'rel' => 'noopener']
        );
    }
    echo html_writer::end_div();
    echo html_writer::end_div();
} else {
    echo $OUTPUT->notification(get_string('extension_store_notconfigured', 'local_moodle_proctor'), 'info');
}

echo html_writer::start_div('card mb-4');
echo html_writer::div(get_string('extension_manual_title', 'local_moodle_proctor'), 'card-header');
echo html_writer::start_div('card-body');
echo format_text(get_string('extension_manual_steps', 'local_moodle_proctor'), FORMAT_MARKDOWN);
echo html_writer::empty_tag('br');
echo html_writer::link(
    $githubzip,
    get_string('extension_download_zip', 'local_moodle_proctor'),
    ['class' => 'btn btn-outline-secondary', 'target' => '_blank', 'rel' => 'noopener']
);
echo html_writer::end_div();
echo html_writer::end_div();

if ($courseid) {
    echo html_writer::link(
        new moodle_url('/course/view.php', ['id' => $courseid]),
        get_string('extension_backcourse', 'local_moodle_proctor'),
        ['class' => 'btn btn-link']
    );
}

echo $OUTPUT->footer();
