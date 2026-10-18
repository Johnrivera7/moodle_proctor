<?php
// This file is part of Moodle - http://moodle.org/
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
 * Proctoring violations list and release of blocked attempts.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Academic integrity violations: evidence, history and "give another chance".
 */
require_once(__DIR__ . '/../../config.php');

use local_moodle_proctor\violation_manager;

require_login();

$courseid = required_param('courseid', PARAM_INT);
$highlight = optional_param('id', 0, PARAM_INT);
$quizid = optional_param('quizid', 0, PARAM_INT);
$context = context_course::instance($courseid);
// Opened from a quiz ("Supervisión" tab): stay inside the quiz, with its tabs.
$cm = $quizid ? get_coursemodule_from_instance('quiz', $quizid, $courseid, false, MUST_EXIST) : null;
if ($cm) {
    require_login($courseid, false, $cm);
} else {
    require_course_login($courseid);
}
require_capability('local/moodle_proctor:viewreports', $context);
$canrelease = has_capability('local/moodle_proctor:releaseattempt', $context);

$pageurl = new moodle_url('/local/moodle_proctor/violations.php', array_filter(['courseid' => $courseid, 'quizid' => $quizid]));

// Release (give another chance).
$releaseattempt = optional_param('release', 0, PARAM_INT);
if ($releaseattempt && $canrelease && confirm_sesskey()) {
    $own = $DB->record_exists('local_moodle_proctor_violation', ['attemptid' => $releaseattempt, 'courseid' => $courseid]);
    if ($own) {
        $note = trim(optional_param('note', '', PARAM_TEXT));
        $count = violation_manager::release($releaseattempt, (int) $USER->id, $note);
        redirect(
            $pageurl,
            get_string('violation_released', 'local_moodle_proctor', $count),
            null,
            \core\output\notification::NOTIFY_SUCCESS
        );
    }
}

$PAGE->set_url($pageurl);
if ($cm) {
    $PAGE->set_cm($cm);
    $PAGE->set_pagelayout('incourse');
    $PAGE->set_title(format_string($cm->name) . ': ' . get_string('violations_heading', 'local_moodle_proctor'));
    $PAGE->set_heading(format_string($PAGE->course->fullname));
} else {
    $PAGE->set_context($context);
    $PAGE->set_title(get_string('violations_heading', 'local_moodle_proctor'));
    $PAGE->set_heading(get_string('violations_heading', 'local_moodle_proctor'));
}

echo $OUTPUT->header();
if ($cm) {
    echo $OUTPUT->heading(get_string('violations_heading', 'local_moodle_proctor'), 3);
}
echo html_writer::tag('p', get_string('violations_intro', 'local_moodle_proctor'), ['class' => 'text-muted']);
if ($quizid) {
    echo html_writer::link(
        new moodle_url('/local/moodle_proctor/violations.php', ['courseid' => $courseid]),
        get_string('violations_all_quizzes', 'local_moodle_proctor'),
        ['class' => 'd-block mb-3']
    );
}

$rows = $DB->get_records_sql(
    "SELECT v.*, u.firstname, u.lastname, u.firstnamephonetic, u.lastnamephonetic, u.middlename, u.alternatename,
            u.email, q.name AS quizname
       FROM {local_moodle_proctor_violation} v
       JOIN {user} u ON u.id = v.userid
  LEFT JOIN {quiz} q ON q.id = v.quizid
      WHERE v.courseid = :courseid" . ($quizid ? " AND v.quizid = :quizid" : "") . "
   ORDER BY CASE WHEN v.status = 1 THEN 0 ELSE 1 END, v.timecreated DESC",
    ['courseid' => $courseid, 'quizid' => $quizid],
    0,
    500
);

if (!$rows) {
    echo $OUTPUT->notification(get_string('violations_none', 'local_moodle_proctor'), 'info');
    echo $OUTPUT->footer();
    exit;
}

$statuslabels = [
    violation_manager::STATUS_BLOCKED => html_writer::span(
        get_string('violation_status_blocked', 'local_moodle_proctor'),
        'badge bg-danger'
    ),
    violation_manager::STATUS_RELEASED => html_writer::span(
        get_string('violation_status_released', 'local_moodle_proctor'),
        'badge bg-success'
    ),
    violation_manager::STATUS_RECORDED => html_writer::span(
        get_string('violation_status_recorded', 'local_moodle_proctor'),
        'badge bg-warning text-dark'
    ),
];

$table = new html_table();
$table->head = [
    get_string('violations_evidence', 'local_moodle_proctor'),
    get_string('reports_user', 'local_moodle_proctor'),
    get_string('violations_quiz', 'local_moodle_proctor'),
    get_string('violations_reason', 'local_moodle_proctor'),
    get_string('enrollments_date', 'local_moodle_proctor'),
    get_string('violations_status', 'local_moodle_proctor'),
    '',
];
$table->data = [];
$releaseshown = [];

foreach ($rows as $v) {
    $evidence = '—';
    if (!empty($v->evidencepath)) {
        $url = new moodle_url('/local/moodle_proctor/serve_violation.php', ['id' => $v->id]);
        $evidence = html_writer::link($url, html_writer::empty_tag('img', [
            'src' => $url->out(false), 'width' => 120, 'class' => 'border rounded',
            'alt' => get_string('violations_evidence', 'local_moodle_proctor'),
        ]), ['target' => '_blank']);
    }

    $detail = json_decode((string) $v->detail, true) ?: [];
    $reason = html_writer::tag('strong', s(violation_manager::reason_label($v->reason)));
    $facts = [];
    if (isset($detail['similarity']) && $detail['similarity'] !== null) {
        $facts[] = get_string('violations_similarity', 'local_moodle_proctor', (object) [
            'similarity' => round((float) $detail['similarity']),
            'threshold' => round((float) ($detail['threshold'] ?? 0)),
        ]);
    }
    if (isset($detail['facecount']) && (int) $detail['facecount'] >= 0) {
        $facts[] = get_string('violations_facecount', 'local_moodle_proctor', (int) $detail['facecount']);
    }
    if (!empty($detail['engine'])) {
        $facts[] = get_string('violations_engine', 'local_moodle_proctor', s($detail['engine'])
            . (!empty($detail['confirmed']) ? ' ✓' : ''));
    }
    if ($facts) {
        $reason .= html_writer::div(s(implode(' · ', $facts)), 'small text-muted');
    }

    $status = $statuslabels[(int) $v->status] ?? '';
    if ((int) $v->status === violation_manager::STATUS_RELEASED) {
        $by = $DB->get_record('user', ['id' => $v->releasedby]);
        $status .= html_writer::div(s(get_string('violation_released_by', 'local_moodle_proctor', (object) [
            'user' => $by ? fullname($by) : '—',
            'time' => userdate((int) $v->timereleased),
        ])), 'small text-muted');
        if (trim((string) $v->releasenote) !== '') {
            $status .= html_writer::div(s($v->releasenote), 'small fst-italic');
        }
    }

    $action = '';
    if ($canrelease && (int) $v->status === violation_manager::STATUS_BLOCKED && empty($releaseshown[$v->attemptid])) {
        $releaseshown[$v->attemptid] = true;
        $action = html_writer::start_tag('form', ['method' => 'post', 'action' => $pageurl->out(false)])
            . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'sesskey', 'value' => sesskey()])
            . html_writer::empty_tag('input', ['type' => 'hidden', 'name' => 'release', 'value' => $v->attemptid])
            . html_writer::empty_tag('input', ['type' => 'text', 'name' => 'note', 'class' => 'form-control form-control-sm mb-1',
                'placeholder' => get_string('violation_release_note', 'local_moodle_proctor')])
            . html_writer::empty_tag('input', ['type' => 'submit', 'class' => 'btn btn-sm btn-primary',
                'value' => get_string('violation_release', 'local_moodle_proctor')])
            . html_writer::end_tag('form');
    }

    $row = new html_table_row([
        $evidence,
        fullname($v) . html_writer::tag('br', '') . html_writer::tag('small', s($v->email)),
        s($v->quizname ?? '—'),
        $reason,
        userdate((int) $v->timecreated),
        $status,
        $action,
    ]);
    if ((int) $v->id === $highlight) {
        $row->attributes['class'] = 'table-warning';
    }
    $table->data[] = $row;
}

echo html_writer::table($table);
echo $OUTPUT->footer();
