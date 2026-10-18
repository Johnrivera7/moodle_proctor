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
 * Identity verification report.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_moodle_proctor\face_usage_manager;
use local_moodle_proctor\rut_helper;

require_login();

$courseid = optional_param('courseid', 0, PARAM_INT);
$context = $courseid ? context_course::instance($courseid) : context_system::instance();
require_capability('local/moodle_proctor:viewreports', $context);
if ($courseid) {
    require_course_login($courseid);
}

$PAGE->set_url(new moodle_url('/local/moodle_proctor/identity_report.php', ['courseid' => $courseid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('identity_report_title', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('identity_report_title', 'local_moodle_proctor'));

echo $OUTPUT->header();

// Navigation tabs (shared with reports.php / enrollments.php).
echo html_writer::start_div('mb-3');
echo html_writer::link(
    new moodle_url('/local/moodle_proctor/reports.php', ['courseid' => $courseid]),
    get_string('reports_tab_sessions', 'local_moodle_proctor'),
    ['class' => 'btn btn-outline-secondary me-2']
);
echo html_writer::link(
    new moodle_url('/local/moodle_proctor/enrollments.php', ['courseid' => $courseid]),
    get_string('reports_tab_enrollments', 'local_moodle_proctor'),
    ['class' => 'btn btn-outline-secondary me-2']
);
echo html_writer::link(
    new moodle_url('/local/moodle_proctor/identity_report.php', ['courseid' => $courseid]),
    get_string('identity_report_tab', 'local_moodle_proctor'),
    ['class' => 'btn btn-secondary me-2']
);
echo html_writer::end_div();

// Course selector.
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

// Quiz-entry facial verifications.
echo $OUTPUT->heading(get_string('identity_report_quiz_heading', 'local_moodle_proctor'), 4);

$params = ['src' => face_usage_manager::SOURCE_QUIZ];
$where = 'f.source = :src';
if ($courseid) {
    $where .= ' AND f.courseid = :courseid';
    $params['courseid'] = $courseid;
}
$sql = "SELECT f.*, u.firstname, u.lastname, u.email, q.name AS quizname, c.shortname AS courseshort
          FROM {local_moodle_proctor_facematch} f
          JOIN {user} u ON u.id = f.userid
     LEFT JOIN {quiz} q ON q.id = f.quizid
     LEFT JOIN {course} c ON c.id = f.courseid
         WHERE $where
      ORDER BY f.timecreated DESC";
$checks = $DB->get_records_sql($sql, $params, 0, 300);

if (!$checks) {
    echo $OUTPUT->notification(get_string('identity_report_nostudents', 'local_moodle_proctor'), 'info');
} else {
    $table = new html_table();
    $table->attributes['class'] = 'generaltable';
    $table->head = [
        get_string('identity_report_col_when', 'local_moodle_proctor'),
        get_string('reports_user', 'local_moodle_proctor'),
        get_string('identity_report_col_quiz', 'local_moodle_proctor'),
        get_string('identity_report_col_score', 'local_moodle_proctor'),
        get_string('identity_report_col_status', 'local_moodle_proctor'),
        '',
    ];
    foreach ($checks as $c) {
        if (!$c->success) {
            $status = html_writer::tag('span', s($c->errormsg ?: get_string('no')), ['class' => 'text-danger']);
        } else if ($c->matched) {
            $status = html_writer::tag(
                'span',
                get_string('identity_report_ok_badge', 'local_moodle_proctor'),
                ['class' => 'badge bg-success']
            );
        } else {
            $status = html_writer::tag(
                'span',
                get_string('identity_report_mismatch_badge', 'local_moodle_proctor'),
                ['class' => 'badge bg-danger']
            );
        }
        $view = (!empty($c->sourceimg) || !empty($c->targetimg))
            ? html_writer::link(
                new moodle_url('/local/moodle_proctor/face_log.php', ['id' => $c->id]),
                get_string('face_report_view', 'local_moodle_proctor'),
                ['class' => 'btn btn-sm btn-secondary']
            )
            : '';
        $table->data[] = [
            userdate($c->timecreated),
            fullname($c) . html_writer::tag('br', '') . html_writer::tag('small', s($c->email)),
            $c->quizname ? format_string($c->quizname) : '—',
            format_float($c->similarity, 1) . '%',
            $status,
            $view,
        ];
    }
    echo html_writer::table($table);
}

// Enrollment identity registration.
echo $OUTPUT->heading(get_string('identity_report_enroll_heading', 'local_moodle_proctor'), 4);

$eparams = [];
$ewhere = 'e.status = 1';
if ($courseid) {
    $ewhere .= ' AND e.courseid = :courseid';
    $eparams['courseid'] = $courseid;
}
$esql = "SELECT e.*, u.firstname, u.lastname, u.email
           FROM {local_moodle_proctor_enroll} e
           JOIN {user} u ON u.id = e.userid
          WHERE $ewhere
       ORDER BY e.timemodified DESC";
$enrolls = $DB->get_records_sql($esql, $eparams, 0, 300);

if (!$enrolls) {
    echo $OUTPUT->notification(get_string('enrollments_none', 'local_moodle_proctor'), 'info');
} else {
    $etable = new html_table();
    $etable->attributes['class'] = 'generaltable';
    $etable->head = [
        get_string('reports_user', 'local_moodle_proctor'),
        get_string('identity_ocr_rut_label', 'local_moodle_proctor'),
        get_string('identity_ocr_name_label', 'local_moodle_proctor'),
        get_string('enrollments_match', 'local_moodle_proctor'),
        get_string('identity_report_col_status', 'local_moodle_proctor'),
    ];
    foreach ($enrolls as $e) {
        $match = $e->facematchscore !== null ? round((float) $e->facematchscore) . '%' : '—';
        $status = !empty($e->faceverified)
            ? html_writer::tag(
                'span',
                get_string('identity_report_enrolled', 'local_moodle_proctor'),
                ['class' => 'badge bg-success']
            )
            : html_writer::tag(
                'span',
                get_string('identity_report_notenrolled', 'local_moodle_proctor'),
                ['class' => 'badge bg-secondary']
            );
        $etable->data[] = [
            fullname($e) . html_writer::tag('br', '') . html_writer::tag('small', s($e->email)),
            s($e->idrut !== '' ? rut_helper::format_display($e->idrut) : '—'),
            s($e->idfullname ?: '—'),
            s($match),
            $status,
        ];
    }
    echo html_writer::table($etable);
}

echo $OUTPUT->footer();
