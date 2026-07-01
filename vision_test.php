<?php
require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_moodle_proctor\google_vision_ocr;

require_login();
$context = context_system::instance();
require_capability('local/moodle_proctor:manage', $context);

$action = optional_param('action', '', PARAM_ALPHA);

$PAGE->set_url(new moodle_url('/local/moodle_proctor/vision_test.php'));
$PAGE->set_context($context);
$PAGE->set_title(get_string('vision_test_heading', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('vision_test_heading', 'local_moodle_proctor'));

echo $OUTPUT->header();

$config = local_moodle_proctor_get_config();
$status = google_vision_ocr::status();
$endpoint = google_vision_ocr::api_base_url();
$key = google_vision_ocr::api_key();
$keyhint = $key !== '' ? (substr($key, 0, 8) . '…') : get_string('vision_test_no_key', 'local_moodle_proctor');

echo $OUTPUT->heading(get_string('vision_test_config', 'local_moodle_proctor'), 4);

$configrows = [
    get_string('settings_enablegooglevision', 'local_moodle_proctor') => !empty($config->enablegooglevision)
        ? get_string('yes') : get_string('no'),
    get_string('settings_googlevisionregion', 'local_moodle_proctor') => $endpoint,
    get_string('vision_test_key_hint', 'local_moodle_proctor') => s($keyhint),
    get_string('settings_googlevision_status', 'local_moodle_proctor') => $status['detail'],
];
$configtable = new html_table();
$configtable->attributes['class'] = 'generaltable w-auto';
foreach ($configrows as $label => $value) {
    $row = new html_table_row();
    $row->cells = [
        new html_table_cell($label),
        new html_table_cell($value),
    ];
    $configtable->data[] = $row;
}
echo html_writer::table($configtable);

if (!$status['ok']) {
    echo $OUTPUT->notification(get_string('vision_test_not_ready', 'local_moodle_proctor'), 'warning');
}

if ($action === 'ping' && confirm_sesskey()) {
    echo $OUTPUT->heading(get_string('vision_test_ping_result', 'local_moodle_proctor'), 4);
    $ping = google_vision_ocr::verify_api_access();
    $type = $ping['ok'] ? 'success' : 'error';
    $msg = $ping['ok']
        ? get_string('vision_test_ping_ok', 'local_moodle_proctor', (object) [
            'http' => $ping['httpcode'],
            'ms' => $ping['latency_ms'],
            'endpoint' => $ping['endpoint'],
        ])
        : get_string('vision_test_ping_fail', 'local_moodle_proctor', (object) [
            'http' => $ping['httpcode'],
            'error' => $ping['error'],
        ]);
    echo $OUTPUT->notification($msg, $type);
}

if (!empty($_FILES['idphoto']['tmp_name']) && is_uploaded_file($_FILES['idphoto']['tmp_name']) && confirm_sesskey()) {
    echo $OUTPUT->heading(get_string('vision_test_upload_result', 'local_moodle_proctor'), 4);

    $maxbytes = 8 * 1024 * 1024;
    $size = (int) ($_FILES['idphoto']['size'] ?? 0);
    $tmp = $_FILES['idphoto']['tmp_name'];
    $error = '';

    if ($size <= 0 || $size > $maxbytes) {
        $error = get_string('vision_test_upload_size', 'local_moodle_proctor');
    } else {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $tmp) : '';
        if ($finfo) {
            finfo_close($finfo);
        }
        $allowed = ['image/jpeg', 'image/png', 'image/jpg'];
        if (!in_array($mime, $allowed, true)) {
            $error = get_string('vision_test_upload_mime', 'local_moodle_proctor', s($mime));
        }
    }

    if ($error !== '') {
        echo $OUTPUT->notification($error, 'error');
    } else {
        $result = google_vision_ocr::parse_id_card_file($tmp);
        $type = $result['success'] ? 'success' : 'error';
        $summary = $result['success']
            ? get_string('vision_test_ocr_ok', 'local_moodle_proctor', (object) ['http' => $result['httpcode']])
            : get_string('vision_test_ocr_fail', 'local_moodle_proctor', (object) [
                'http' => $result['httpcode'],
                'error' => $result['error'],
            ]);
        echo $OUTPUT->notification($summary, $type);

        if ($result['success'] && !empty($result['data'])) {
            $data = $result['data'];
            $fieldtable = new html_table();
            $fieldtable->head = [
                get_string('vision_test_field', 'local_moodle_proctor'),
                get_string('vision_test_value', 'local_moodle_proctor'),
            ];
            $fieldtable->attributes['class'] = 'generaltable';
            $fields = [
                'rutdisplay' => get_string('identity_ocr_rut_label', 'local_moodle_proctor'),
                'apellidos' => get_string('identity_zone_apellidos', 'local_moodle_proctor'),
                'nombres' => get_string('identity_zone_nombres', 'local_moodle_proctor'),
                'birthdate' => get_string('identity_zone_fechanac', 'local_moodle_proctor'),
                'nacionalidad' => get_string('identity_zone_nacionalidad', 'local_moodle_proctor'),
                'sexo' => get_string('identity_zone_sexo', 'local_moodle_proctor'),
            ];
            foreach ($fields as $key => $label) {
                $val = trim((string) ($data[$key] ?? ''));
                if ($val === '') {
                    continue;
                }
                $row = new html_table_row();
                $row->cells = [new html_table_cell($label), new html_table_cell(s($val))];
                $fieldtable->data[] = $row;
            }
            if (!empty($fieldtable->data)) {
                echo html_writer::tag('p', get_string('vision_test_parsed_fields', 'local_moodle_proctor'));
                echo html_writer::table($fieldtable);
            } else {
                echo $OUTPUT->notification(get_string('vision_test_no_fields', 'local_moodle_proctor'), 'info');
            }
        }

        if (!empty($result['rawtext'])) {
            $preview = $result['rawtext'];
            if (core_text::strlen($preview) > 4000) {
                $preview = core_text::substr($preview, 0, 4000) . '…';
            }
            echo html_writer::tag('p', get_string('vision_test_rawtext', 'local_moodle_proctor'));
            echo html_writer::tag('pre', s($preview), ['class' => 'p-3 bg-light border rounded small']);
        }
    }
}

echo $OUTPUT->heading(get_string('vision_test_actions', 'local_moodle_proctor'), 4);

echo html_writer::start_tag('form', [
    'method' => 'post',
    'action' => (new moodle_url('/local/moodle_proctor/vision_test.php', ['action' => 'ping']))->out(false),
    'class' => 'mb-4',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::tag('p', get_string('vision_test_ping_desc', 'local_moodle_proctor'));
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'btn btn-secondary',
    'value' => get_string('vision_test_ping_button', 'local_moodle_proctor'),
]);
echo html_writer::end_tag('form');

echo html_writer::start_tag('form', [
    'method' => 'post',
    'enctype' => 'multipart/form-data',
    'action' => (new moodle_url('/local/moodle_proctor/vision_test.php'))->out(false),
    'class' => 'mb-4',
]);
echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
echo html_writer::tag('p', get_string('vision_test_upload_desc', 'local_moodle_proctor'));
echo html_writer::empty_tag('input', [
    'type' => 'file',
    'name' => 'idphoto',
    'accept' => 'image/jpeg,image/png',
    'class' => 'form-control mb-2',
    'required' => 'required',
]);
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'class' => 'btn btn-primary',
    'value' => get_string('vision_test_upload_button', 'local_moodle_proctor'),
]);
echo html_writer::end_tag('form');

echo html_writer::tag('p', get_string('vision_test_help', 'local_moodle_proctor'));
echo html_writer::link(
    new moodle_url('/admin/settings.php', ['section' => 'local_moodle_proctor_settings']),
    get_string('settings_install', 'local_moodle_proctor')
);
echo ' | ';
echo html_writer::link(
    new moodle_url('/local/moodle_proctor/enrollment.php'),
    get_string('vision_test_enrollment_link', 'local_moodle_proctor')
);

echo $OUTPUT->footer();
