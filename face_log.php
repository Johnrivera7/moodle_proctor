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
 * Face comparison log.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_moodle_proctor\face_usage_manager;

require_login();

$id = required_param('id', PARAM_INT);
$log = $DB->get_record('local_moodle_proctor_facematch', ['id' => $id], '*', MUST_EXIST);

// Admins with manage, or teachers with viewreports on the record's course.
$context = context_system::instance();
$allowed = has_capability('local/moodle_proctor:manage', $context);
if (!$allowed && (int) $log->courseid > 0) {
    $context = context_course::instance($log->courseid);
    $allowed = has_capability('local/moodle_proctor:viewreports', $context);
}
if (!$allowed) {
    require_capability('local/moodle_proctor:manage', context_system::instance());
}

$PAGE->set_url(new moodle_url('/local/moodle_proctor/face_log.php', ['id' => $id]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('face_log_title', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('face_log_title', 'local_moodle_proctor'));

echo $OUTPUT->header();

$user = core_user::get_user($log->userid, '*', IGNORE_MISSING);
$sourcelabels = [
    face_usage_manager::SOURCE_ENROLLMENT => get_string('face_report_source_enrollment', 'local_moodle_proctor'),
    face_usage_manager::SOURCE_FACETEST => get_string('face_report_source_facetest', 'local_moodle_proctor'),
    face_usage_manager::SOURCE_QUIZ => get_string('face_report_source_quiz_entry', 'local_moodle_proctor'),
];

$courselabel = '-';
if ((int) $log->courseid > 0) {
    $course = get_course($log->courseid, false, IGNORE_MISSING);
    $courselabel = $course ? format_string($course->fullname) : ('#' . $log->courseid);
}

$meta = new html_table();
$meta->attributes['class'] = 'generaltable w-auto';
$meta->data = [
    [get_string('face_report_col_date', 'local_moodle_proctor'), userdate($log->timecreated)],
    [get_string('face_report_col_user', 'local_moodle_proctor'), $user ? fullname($user) : ('#' . $log->userid)],
    [get_string('face_report_col_course', 'local_moodle_proctor'), $courselabel],
    [get_string('face_report_col_source', 'local_moodle_proctor'), $sourcelabels[$log->source] ?? s($log->source)],
    [get_string('facetest_similarity', 'local_moodle_proctor'), format_float($log->similarity, 2) . '%'],
    [get_string('facetest_threshold', 'local_moodle_proctor'), format_float($log->threshold, 2) . '%'],
    [get_string('face_report_col_result', 'local_moodle_proctor'), $log->matched
        ? get_string('face_report_matched', 'local_moodle_proctor')
        : get_string('face_report_notmatched', 'local_moodle_proctor')],
    ['HTTP', (int) $log->httpcode],
];
echo html_writer::table($meta);

if (!$log->success && !empty($log->errormsg)) {
    echo $OUTPUT->notification(s($log->errormsg), 'error');
}

echo html_writer::start_div('row');
if (!empty($log->sourceimg)) {
    echo html_writer::start_div('col-md-6');
    echo html_writer::tag('h5', get_string('face_log_reference', 'local_moodle_proctor'));
    echo html_writer::empty_tag('img', [
        'src' => (new moodle_url('/local/moodle_proctor/serve_face.php', ['id' => $id, 'which' => 'source']))->out(false),
        'class' => 'img-fluid border rounded',
        'style' => 'max-width:360px',
        'alt' => 'reference',
    ]);
    echo html_writer::end_div();
}
if (!empty($log->targetimg)) {
    echo html_writer::start_div('col-md-6');
    echo html_writer::tag('h5', get_string('face_log_live', 'local_moodle_proctor'));
    echo html_writer::empty_tag('img', [
        'src' => (new moodle_url('/local/moodle_proctor/serve_face.php', ['id' => $id, 'which' => 'target']))->out(false),
        'class' => 'img-fluid border rounded',
        'style' => 'max-width:360px',
        'alt' => 'live',
    ]);
    echo html_writer::end_div();
}
echo html_writer::end_div();

$backurl = has_capability('local/moodle_proctor:manage', context_system::instance())
    ? new moodle_url('/local/moodle_proctor/face_report.php')
    : new moodle_url('/local/moodle_proctor/identity_report.php', ['courseid' => $log->courseid]);
echo html_writer::tag('p', html_writer::link($backurl, get_string('back')), ['class' => 'mt-3']);

echo $OUTPUT->footer();
