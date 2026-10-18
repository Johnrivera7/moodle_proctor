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
 * Proctoring session reports.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

require_login();

$courseid = optional_param('courseid', 0, PARAM_INT);
$context = $courseid ? context_course::instance($courseid) : context_system::instance();
require_capability('local/moodle_proctor:viewreports', $context);
if ($courseid) {
    require_course_login($courseid);
}

$PAGE->set_url(new moodle_url('/local/moodle_proctor/reports.php', ['courseid' => $courseid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('reports_heading', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('reports_heading', 'local_moodle_proctor'));

echo $OUTPUT->header();

$reportsurl = new moodle_url('/local/moodle_proctor/reports.php', ['courseid' => $courseid]);
$enrollmentsurl = new moodle_url('/local/moodle_proctor/enrollments.php', ['courseid' => $courseid]);
echo html_writer::start_div('mb-3');
echo html_writer::link(
    $reportsurl,
    get_string('reports_tab_sessions', 'local_moodle_proctor'),
    ['class' => 'btn btn-secondary me-2']
);
echo html_writer::link(
    $enrollmentsurl,
    get_string('reports_tab_enrollments', 'local_moodle_proctor'),
    ['class' => 'btn btn-outline-secondary me-2']
);
echo html_writer::link(
    new moodle_url('/local/moodle_proctor/identity_report.php', ['courseid' => $courseid]),
    get_string('identity_report_tab', 'local_moodle_proctor'),
    ['class' => 'btn btn-outline-secondary me-2']
);
if ($courseid) {
    echo html_writer::link(
        new moodle_url('/local/moodle_proctor/violations.php', ['courseid' => $courseid]),
        get_string('violations_heading', 'local_moodle_proctor'),
        ['class' => 'btn btn-outline-danger me-2']
    );
}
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

$incparams = [];
$incsql = "SELECT i.type, COUNT(1) AS cnt
             FROM {local_moodle_proctor_incident} i
             JOIN {local_moodle_proctor_session} s ON s.id = i.sessionid
            WHERE 1=1";
if ($courseid) {
    $incsql .= " AND s.courseid = :courseid";
    $incparams['courseid'] = $courseid;
}
$incsql .= " GROUP BY i.type ORDER BY cnt DESC";
$incidentsummary = $DB->get_records_sql($incsql, $incparams);

if ($incidentsummary) {
    echo $OUTPUT->heading(get_string('reports_incident_summary', 'local_moodle_proctor'), 4);
    $sumtable = new html_table();
    $sumtable->head = [
        get_string('reports_incident_type', 'local_moodle_proctor'),
        get_string('reports_incident_count', 'local_moodle_proctor'),
    ];
    foreach ($incidentsummary as $row) {
        $sumtable->data[] = [s($row->type), (int) $row->cnt];
    }
    echo html_writer::table($sumtable);
}

$params = [];
$sql = "SELECT s.*, u.firstname, u.lastname, u.email, q.name AS quizname, c.fullname AS coursename
          FROM {local_moodle_proctor_session} s
          JOIN {user} u ON u.id = s.userid
          JOIN {quiz} q ON q.id = s.quizid
          JOIN {course} c ON c.id = s.courseid
         WHERE 1=1";
if ($courseid) {
    $sql .= " AND s.courseid = :courseid";
    $params['courseid'] = $courseid;
}
$sql .= " ORDER BY s.timestarted DESC";

$sessions = $DB->get_records_sql($sql, $params, 0, 200);

echo $OUTPUT->heading(get_string('reports_tab_sessions', 'local_moodle_proctor'), 4);

if (!$sessions) {
    echo $OUTPUT->notification(get_string('reports_nosessions', 'local_moodle_proctor'), 'info');
    echo $OUTPUT->footer();
    exit;
}

$table = new html_table();
$table->head = [
    get_string('reports_course', 'local_moodle_proctor'),
    get_string('reports_quiz', 'local_moodle_proctor'),
    get_string('reports_user', 'local_moodle_proctor'),
    get_string('reports_incidents', 'local_moodle_proctor'),
    '',
];
$table->data = [];

foreach ($sessions as $session) {
    $viewurl = new moodle_url('/local/moodle_proctor/session.php', ['id' => $session->id]);
    $table->data[] = [
        format_string($session->coursename),
        format_string($session->quizname),
        fullname($session) . ' (' . $session->email . ')',
        (int) $session->incidentcount,
        html_writer::link($viewurl, get_string('reports_view', 'local_moodle_proctor')),
    ];
}

echo html_writer::table($table);
echo $OUTPUT->footer();
