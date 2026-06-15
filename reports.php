<?php
require_once(__DIR__ . '/../../config.php');

require_login();
require_capability('local/moodle_proctor:viewreports', context_system::instance());

$courseid = optional_param('courseid', 0, PARAM_INT);

$PAGE->set_url(new moodle_url('/local/moodle_proctor/reports.php', ['courseid' => $courseid]));
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('reports_heading', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('reports_heading', 'local_moodle_proctor'));

echo $OUTPUT->header();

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
