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
 * ID card OCR log.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_moodle_proctor\ocr_usage_manager;

require_login();
$context = context_system::instance();
require_capability('local/moodle_proctor:manage', $context);

$id = required_param('id', PARAM_INT);
$log = $DB->get_record('local_moodle_proctor_ocr_log', ['id' => $id], '*', MUST_EXIST);

$PAGE->set_url(new moodle_url('/local/moodle_proctor/ocr_log.php', ['id' => $id]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('ocr_log_title', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('ocr_log_title', 'local_moodle_proctor'));

echo $OUTPUT->header();

$user = core_user::get_user($log->userid, '*', MUST_EXIST);
$meta = new html_table();
$meta->attributes['class'] = 'generaltable w-auto';
$meta->data = [
    [get_string('ocr_report_col_date', 'local_moodle_proctor'), userdate($log->timecreated)],
    [get_string('ocr_report_col_user', 'local_moodle_proctor'), fullname($user)],
    [get_string('ocr_report_col_type', 'local_moodle_proctor'), !empty($log->istest)
        ? get_string('ocr_report_type_test', 'local_moodle_proctor')
        : get_string('ocr_report_type_enrollment', 'local_moodle_proctor')],
    [get_string('ocr_report_col_course', 'local_moodle_proctor'), (function () use ($log) {
        if ((int) $log->courseid <= 0) {
            return '-';
        }
        $course = get_course($log->courseid, false, IGNORE_MISSING);
        return $course ? format_string($course->shortname) : ('#' . $log->courseid);
    })()],
    [get_string('vision_test_engine', 'local_moodle_proctor'), s($log->engine)],
    ['HTTP', (int) $log->httpcode],
];
echo html_writer::table($meta);

if (!empty($log->imagerelpath)) {
    echo html_writer::empty_tag('img', [
        'src' => (new moodle_url('/local/moodle_proctor/serve_ocr.php', ['id' => $id]))->out(false),
        'alt' => get_string('ocr_report_image', 'local_moodle_proctor'),
        'class' => 'img-fluid border rounded mb-3',
        'style' => 'max-width:640px',
    ]);
}

$payload = json_decode((string) $log->resultjson, true);
$data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
$rows = ocr_usage_manager::format_parsed_rows($data);
if ($rows !== []) {
    echo $OUTPUT->heading(get_string('vision_test_parsed_fields', 'local_moodle_proctor'), 4);
    $fieldtable = new html_table();
    $fieldtable->head = [
        get_string('vision_test_field', 'local_moodle_proctor'),
        get_string('vision_test_value', 'local_moodle_proctor'),
    ];
    foreach ($rows as $row) {
        $r = new html_table_row();
        $r->cells = [new html_table_cell($row['label']), new html_table_cell(s($row['value']))];
        $fieldtable->data[] = $r;
    }
    echo html_writer::table($fieldtable);
}

$raw = (string) ($payload['rawtext'] ?? '');
if ($raw !== '') {
    echo html_writer::tag('p', get_string('vision_test_rawtext', 'local_moodle_proctor'));
    echo html_writer::tag('pre', s($raw), ['class' => 'p-3 bg-light border rounded small']);
}

if (!$log->success && !empty($log->errormsg)) {
    echo $OUTPUT->notification(s($log->errormsg), 'error');
}

echo html_writer::tag(
    'p',
    html_writer::link(
        new moodle_url('/local/moodle_proctor/ocr_report.php'),
        get_string('ocr_report_title', 'local_moodle_proctor')
    )
);

echo $OUTPUT->footer();
