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
 * List of student identity enrollments.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_moodle_proctor\enrollment_manager;
use local_moodle_proctor\rut_helper;
use local_moodle_proctor\storage_manager;

require_login();

$courseid = optional_param('courseid', 0, PARAM_INT);
$context = $courseid ? context_course::instance($courseid) : context_system::instance();
require_capability('local/moodle_proctor:viewreports', $context);
if ($courseid) {
    require_course_login($courseid);
}

$PAGE->set_url(new moodle_url('/local/moodle_proctor/enrollments.php', ['courseid' => $courseid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('enrollments_heading', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('enrollments_heading', 'local_moodle_proctor'));

echo $OUTPUT->header();

$reportsurl = new moodle_url('/local/moodle_proctor/reports.php', ['courseid' => $courseid]);
$enrollmentsurl = new moodle_url('/local/moodle_proctor/enrollments.php', ['courseid' => $courseid]);
echo html_writer::start_div('mb-3');
echo html_writer::link(
    $reportsurl,
    get_string('reports_tab_sessions', 'local_moodle_proctor'),
    ['class' => 'btn btn-outline-secondary me-2']
);
echo html_writer::link(
    $enrollmentsurl,
    get_string('reports_tab_enrollments', 'local_moodle_proctor'),
    ['class' => 'btn btn-secondary me-2']
);
echo html_writer::link(
    new moodle_url('/local/moodle_proctor/identity_report.php', ['courseid' => $courseid]),
    get_string('identity_report_tab', 'local_moodle_proctor'),
    ['class' => 'btn btn-outline-secondary me-2']
);
echo html_writer::end_div();

echo html_writer::start_tag('form', ['method' => 'get', 'class' => 'mb-3 row g-2 align-items-end']);
echo html_writer::start_div('col-auto');
echo html_writer::label(get_string('reports_filter_course', 'local_moodle_proctor'), 'courseid', false, ['class' => 'form-label']);
$courses = $DB->get_records_menu('course', null, 'fullname ASC', 'id, fullname');
echo html_writer::select(
    $courses,
    'courseid',
    $courseid,
    [0 => get_string('reports_all_courses', 'local_moodle_proctor')],
    ['class' => 'form-select', 'id' => 'courseid']
);
echo html_writer::end_div();
echo html_writer::start_div('col-auto');
echo html_writer::empty_tag('input', [
    'type' => 'submit',
    'value' => get_string('reports_filter_apply', 'local_moodle_proctor'),
    'class' => 'btn btn-primary',
]);
echo html_writer::end_div();
echo html_writer::end_tag('form');

$params = [];
$sql = "SELECT e.*, u.firstname, u.lastname, u.email,
               c.fullname AS coursename
          FROM {local_moodle_proctor_enroll} e
          JOIN {user} u ON u.id = e.userid
          LEFT JOIN {course} c ON c.id = e.courseid
         WHERE e.status = 1";
if ($courseid) {
    $sql .= " AND e.courseid = :courseid";
    $params['courseid'] = $courseid;
}
$sql .= " ORDER BY e.timemodified DESC";

$rows = $DB->get_records_sql($sql, $params, 0, 300);
$storage = new storage_manager();

if (!$rows) {
    echo $OUTPUT->notification(get_string('enrollments_none', 'local_moodle_proctor'), 'info');
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->head = [
    get_string('reports_course', 'local_moodle_proctor'),
    get_string('reports_user', 'local_moodle_proctor'),
    get_string('identity_ocr_rut_label', 'local_moodle_proctor'),
    get_string('identity_ocr_name_label', 'local_moodle_proctor'),
    get_string('enrollments_match', 'local_moodle_proctor'),
    get_string('enrollments_photos', 'local_moodle_proctor'),
    get_string('enrollments_date', 'local_moodle_proctor'),
];
$table->data = [];

foreach ($rows as $row) {
    $photos = '';
    if (!empty($row->idphotopath) && $storage->read_file($row->idphotopath) !== null) {
        $idurl = new moodle_url('/local/moodle_proctor/serve_enrollment.php', ['id' => $row->id, 'type' => 'id']);
        $photos .= html_writer::empty_tag('img', [
            'src' => $idurl->out(false),
            'alt' => get_string('identity_review_id', 'local_moodle_proctor'),
            'width' => 90,
            'class' => 'me-1 border',
        ]);
    }
    if (!empty($row->photopath) && $storage->read_file($row->photopath) !== null) {
        $faceurl = new moodle_url('/local/moodle_proctor/serve_enrollment.php', ['id' => $row->id, 'type' => 'face']);
        $photos .= html_writer::empty_tag('img', [
            'src' => $faceurl->out(false),
            'alt' => get_string('identity_review_face', 'local_moodle_proctor'),
            'width' => 90,
            'class' => 'border',
        ]);
    }
    $liveness = '';
    foreach (enrollment_manager::liveness_photo_steps($row) as $step) {
        $label = get_string('identity_liveness_photo_' . $step, 'local_moodle_proctor');
        $url = new moodle_url('/local/moodle_proctor/serve_enrollment.php', [
            'id' => $row->id, 'type' => 'liveness', 'step' => $step,
        ]);
        $liveness .= html_writer::link($url, html_writer::empty_tag('img', [
            'src' => $url->out(false),
            'alt' => $label,
            'title' => $label,
            'width' => 56,
            'class' => 'me-1 border rounded',
        ]), ['target' => '_blank']);
    }
    if ($liveness !== '') {
        $photos .= html_writer::div(
            html_writer::tag(
                'small',
                get_string('identity_review_liveness', 'local_moodle_proctor'),
                ['class' => 'text-muted d-block']
            ) .
            $liveness,
            'mt-1'
        );
    }
    if ($photos === '') {
        $photos = '—';
    }

    // Everything read from the card (front OCR + back OCR), as saved in verifydetail.
    $detail = json_decode((string) ($row->verifydetail ?? ''), true) ?: [];
    $back = is_array($detail['back'] ?? null) ? $detail['back'] : [];
    $fields = [
        'identity_zone_nombres' => $detail['nombres'] ?? '',
        'identity_zone_apellidos' => $detail['apellidos'] ?? '',
        'identity_zone_nacionalidad' => $detail['nacionalidad'] ?? '',
        'identity_zone_sexo' => $detail['sexo'] ?? '',
        'identity_zone_fechanac' => $detail['birthdate'] ?? '',
        'identity_zone_numdoc' => $detail['numdoc'] ?? '',
        'identity_zone_fechaemision' => $detail['fechaemision'] ?? '',
        'identity_zone_fechavenc' => $detail['fechavenc'] ?? '',
        'identity_review_back_birthplace' => $back['lugarnacimiento'] ?? '',
        'identity_review_back_profession' => $back['profesion'] ?? '',
    ];
    $carddata = '';
    foreach ($fields as $key => $value) {
        if ((string) $value !== '') {
            $carddata .= html_writer::tag(
                'dt',
                get_string($key, 'local_moodle_proctor'),
                ['class' => 'col-5 fw-normal text-muted']
            ) .
                html_writer::tag('dd', s((string) $value), ['class' => 'col-7 mb-0']);
        }
    }
    if ($carddata !== '') {
        $carddata = html_writer::tag(
            'details',
            html_writer::tag('summary', get_string('identity_review_front_heading', 'local_moodle_proctor'), ['class' => 'small']) .
            html_writer::tag('dl', $carddata, ['class' => 'row small mb-0 mt-1'])
        );
    }

    $rutdisplay = $row->idrut !== '' ? rut_helper::format_display($row->idrut) : '—';
    $match = $row->facematchscore !== null ? round((float) $row->facematchscore) . '%' : '—';
    $courselabel = $row->courseid ? format_string($row->coursename) : get_string('enrollments_site_wide', 'local_moodle_proctor');

    $table->data[] = [
        $courselabel,
        fullname($row) . html_writer::tag('br', '') . html_writer::tag('small', s($row->email)),
        s($rutdisplay),
        s($row->idfullname ?: '—') . $carddata,
        s($match),
        $photos,
        userdate($row->timemodified),
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
