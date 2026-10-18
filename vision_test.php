<?php
// This file is part of Moodle - https://moodle.org/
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

/**
 * Google Cloud Vision OCR test page.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_moodle_proctor\google_vision_ocr;
use local_moodle_proctor\ocr_usage_manager;
use local_moodle_proctor\aws_rekognition;

require_login();
$context = context_system::instance();
require_capability('local/moodle_proctor:manage', $context);

$action = optional_param('action', '', PARAM_ALPHA);

if ($action === 'ocr') {
    require_sesskey();
    $image = required_param('image', PARAM_RAW);
    $result = \local_moodle_proctor\external\test_vision_ocr::run_test($image);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($result, JSON_UNESCAPED_UNICODE);
    die;
}

$PAGE->set_url(new moodle_url('/local/moodle_proctor/vision_test.php'));
$PAGE->set_context($context);
$PAGE->set_title(get_string('vision_test_heading', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('vision_test_heading', 'local_moodle_proctor'));

$fieldlabels = ocr_usage_manager::parsed_field_labels();
$strings = [
    'ok' => get_string('vision_test_ocr_ok', 'local_moodle_proctor', (object) ['http' => 200]),
    'failed' => get_string('identity_data_read_failed', 'local_moodle_proctor'),
    'cameraerror' => get_string('identity_camera_error', 'local_moodle_proctor'),
    'yes' => get_string('yes'),
    'no' => get_string('no'),
    'analyzing' => get_string('identity_server_reading', 'local_moodle_proctor'),
    'endpoint' => (new moodle_url('/local/moodle_proctor/vision_test.php'))->out(false),
    'nofields' => get_string('vision_test_no_fields', 'local_moodle_proctor'),
    'expired' => get_string('vision_test_expired', 'local_moodle_proctor'),
    'validexpiry' => get_string('vision_test_valid_expiry', 'local_moodle_proctor'),
];
$PAGE->requires->js_call_amd('local_moodle_proctor/vision_test', 'init', [$strings, $fieldlabels]);

echo $OUTPUT->header();

$config = local_moodle_proctor_get_config();
$status = google_vision_ocr::status();
$summary = ocr_usage_manager::usage_summary();
$key = google_vision_ocr::api_key();
$keyhint = $key !== '' ? (substr($key, 0, 8) . '…') : get_string('vision_test_no_key', 'local_moodle_proctor');

echo $OUTPUT->heading(get_string('vision_test_config', 'local_moodle_proctor'), 4);
$configtable = new html_table();
$configtable->attributes['class'] = 'generaltable w-auto';
$configrows = [
    [
        get_string('settings_enablegooglevision', 'local_moodle_proctor'),
        !empty($config->enablegooglevision) ? get_string('yes') : get_string('no'),
    ],
    [get_string('settings_googlevisionregion', 'local_moodle_proctor'), google_vision_ocr::api_base_url()],
    [get_string('vision_test_key_hint', 'local_moodle_proctor'), s($keyhint)],
    [
        get_string('ocr_report_usage', 'local_moodle_proctor'),
        get_string('ocr_report_usage_detail', 'local_moodle_proctor', (object) [
            'used' => $summary->used,
            'limit' => $summary->limit,
            'remaining' => $summary->remaining ?? '∞',
            'month' => $summary->monthlabel,
            'percent' => $summary->percent,
        ]),
    ],
    [get_string('settings_facematchprovider', 'local_moodle_proctor'), aws_rekognition::status()['detail']],
];
foreach ($configrows as $row) {
    $configtable->data[] = $row;
}
echo html_writer::table($configtable);

echo html_writer::div(
    html_writer::link(
        new moodle_url('/local/moodle_proctor/ocr_report.php'),
        get_string('ocr_report_title', 'local_moodle_proctor'),
        ['class' => 'btn btn-outline-secondary btn-sm me-2']
    ) .
    html_writer::link(
        new moodle_url('/admin/settings.php', ['section' => 'local_moodle_proctor_settings']),
        get_string('settings_install', 'local_moodle_proctor'),
        ['class' => 'btn btn-outline-secondary btn-sm']
    ),
    'mb-3'
);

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

if ($action === 'rekping' && confirm_sesskey()) {
    echo $OUTPUT->heading(get_string('vision_test_ping_result', 'local_moodle_proctor'), 4);
    $rek = aws_rekognition::verify_access();
    $msg = $rek['ok']
        ? get_string('rekognition_test_ok', 'local_moodle_proctor', (object) [
            'http' => $rek['httpcode'],
            'ms' => $rek['latency_ms'],
            'endpoint' => $rek['endpoint'],
        ])
        : get_string('rekognition_test_fail', 'local_moodle_proctor', (object) [
            'http' => $rek['httpcode'],
            'error' => $rek['error'],
        ]);
    echo $OUTPUT->notification($msg, $rek['ok'] ? 'success' : 'error');
}

if (aws_rekognition::has_credentials()) {
    echo html_writer::start_tag('form', [
        'method' => 'post',
        'action' => (new moodle_url('/local/moodle_proctor/vision_test.php', ['action' => 'rekping']))->out(false),
        'class' => 'mb-4',
    ]);
    echo html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()]);
    echo html_writer::empty_tag('input', [
        'type' => 'submit',
        'class' => 'btn btn-outline-primary btn-sm',
        'value' => get_string('settings_facematchprovider_rekognition', 'local_moodle_proctor'),
    ]);
    echo html_writer::end_tag('form');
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

echo html_writer::tag('p', get_string('vision_test_upload_desc', 'local_moodle_proctor'));
echo html_writer::tag('p', get_string('vision_test_base64_note', 'local_moodle_proctor'), ['class' => 'text-muted small']);

echo html_writer::start_div('row mb-3');
echo html_writer::start_div('col-md-6');
echo html_writer::tag('video', '', [
    'id' => 'proctor-vision-video',
    'class' => 'w-100 border rounded bg-dark',
    'playsinline' => 'playsinline',
    'autoplay' => 'autoplay',
    'muted' => 'muted',
]);
echo html_writer::start_div('mt-2');
echo html_writer::tag('button', get_string('vision_test_start_camera', 'local_moodle_proctor'), [
    'type' => 'button',
    'class' => 'btn btn-secondary me-1',
    'id' => 'proctor-vision-start-cam',
]);
echo html_writer::tag('button', get_string('vision_test_stop_camera', 'local_moodle_proctor'), [
    'type' => 'button',
    'class' => 'btn btn-outline-secondary me-1',
    'id' => 'proctor-vision-stop-cam',
]);
echo html_writer::tag('button', get_string('vision_test_capture_camera', 'local_moodle_proctor'), [
    'type' => 'button',
    'class' => 'btn btn-primary',
    'id' => 'proctor-vision-capture',
]);
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::start_div('col-md-6');
echo html_writer::empty_tag('img', [
    'id' => 'proctor-vision-preview',
    'class' => 'w-100 border rounded d-none',
    'alt' => 'preview',
]);
echo html_writer::empty_tag('input', [
    'type' => 'file',
    'id' => 'proctor-vision-file',
    'accept' => 'image/jpeg,image/png',
    'class' => 'form-control mt-2',
]);
echo html_writer::end_div();
echo html_writer::end_div();

echo html_writer::div('', 'alert alert-info d-none', ['id' => 'proctor-vision-usage-live']);

echo html_writer::div('', 'alert alert-secondary d-none', ['id' => 'proctor-vision-status']);

echo html_writer::start_div('d-none', ['id' => 'proctor-vision-result']);
echo html_writer::tag('h4', get_string('vision_test_upload_result', 'local_moodle_proctor'));
echo html_writer::div('', '', ['data-role' => 'fields']);
echo html_writer::tag('p', get_string('vision_test_rawtext', 'local_moodle_proctor'));
echo html_writer::tag('pre', '', ['data-role' => 'raw', 'class' => 'p-3 bg-light border rounded small d-none']);
echo html_writer::link(
    '#',
    get_string('ocr_report_view', 'local_moodle_proctor'),
    ['data-role' => 'detail', 'class' => 'btn btn-sm btn-secondary d-none']
);
echo html_writer::end_div();

echo html_writer::tag('p', get_string('vision_test_help', 'local_moodle_proctor'), ['class' => 'mt-4']);

// Facial comparison (2 photos) via Amazon Rekognition.
echo html_writer::tag('hr', '');
echo $OUTPUT->heading(get_string('facetest_heading', 'local_moodle_proctor'), 4);
echo html_writer::tag('p', get_string('facetest_desc', 'local_moodle_proctor'));

if (!aws_rekognition::has_credentials()) {
    echo $OUTPUT->notification(get_string('facetest_not_ready', 'local_moodle_proctor'), 'warning');
} else {
    $facestrings = [
        'needboth' => get_string('facetest_need_both', 'local_moodle_proctor'),
        'running' => get_string('facetest_running', 'local_moodle_proctor'),
        'ok' => get_string('facetest_ok', 'local_moodle_proctor'),
        'similarity' => get_string('facetest_similarity', 'local_moodle_proctor'),
        'threshold' => get_string('facetest_threshold', 'local_moodle_proctor'),
        'matched' => get_string('facetest_matched', 'local_moodle_proctor'),
        'notmatched' => get_string('facetest_notmatched', 'local_moodle_proctor'),
        'cameraerror' => get_string('identity_camera_error', 'local_moodle_proctor'),
        'usage' => get_string('rekognition_usage_detail', 'local_moodle_proctor', (object) [
            'month' => '{month}', 'used' => '{used}', 'limit' => '{limit}',
            'percent' => '{percent}', 'remaining' => '{remaining}',
        ]),
    ];
    $PAGE->requires->js_call_amd('local_moodle_proctor/face_test', 'init', [$facestrings]);

    $panels = [
        ['source', get_string('facetest_source_label', 'local_moodle_proctor')],
        ['target', get_string('facetest_target_label', 'local_moodle_proctor')],
    ];
    echo html_writer::start_div('row mb-3');
    foreach ($panels as $panel) {
        [$role, $label] = $panel;
        echo html_writer::start_div('col-md-6');
        echo html_writer::tag('h5', $label);
        echo html_writer::tag('video', '', [
            'class' => 'w-100 border rounded bg-dark',
            'data-face' => $role . '-video',
            'playsinline' => 'playsinline',
            'autoplay' => 'autoplay',
            'muted' => 'muted',
        ]);
        echo html_writer::empty_tag('img', [
            'class' => 'w-100 border rounded d-none mt-2',
            'data-face' => $role . '-preview',
            'alt' => $label,
        ]);
        echo html_writer::start_div('mt-2');
        echo html_writer::tag('button', get_string('facetest_capture', 'local_moodle_proctor'), [
            'type' => 'button', 'class' => 'btn btn-secondary btn-sm me-1', 'data-face' => $role . '-capture',
        ]);
        echo html_writer::end_div();
        echo html_writer::empty_tag('input', [
            'type' => 'file', 'accept' => 'image/jpeg,image/png',
            'class' => 'form-control form-control-sm mt-2', 'data-face' => $role . '-file',
        ]);
        echo html_writer::end_div();
    }
    echo html_writer::end_div();

    echo html_writer::tag('button', get_string('facetest_compare_button', 'local_moodle_proctor'), [
        'type' => 'button', 'class' => 'btn btn-primary', 'id' => 'proctor-face-compare',
    ]);

    echo html_writer::div('', 'alert d-none mt-3', ['id' => 'proctor-face-status']);
    echo html_writer::div('', 'mt-2 d-none', ['id' => 'proctor-face-result']);

    echo html_writer::div(
        html_writer::link(
            new moodle_url('/local/moodle_proctor/face_report.php'),
            get_string('face_report_title', 'local_moodle_proctor'),
            ['class' => 'btn btn-outline-secondary btn-sm']
        ),
        'mt-3'
    );
}

echo $OUTPUT->footer();
