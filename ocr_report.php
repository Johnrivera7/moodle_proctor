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
 * ID card OCR usage report.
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

$filter = optional_param('filter', 'all', PARAM_ALPHA);
$page = optional_param('page', 0, PARAM_INT);
$perpage = 25;

$PAGE->set_url(new moodle_url('/local/moodle_proctor/ocr_report.php', ['filter' => $filter]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('ocr_report_title', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('ocr_report_title', 'local_moodle_proctor'));

echo $OUTPUT->header();

$summary = ocr_usage_manager::usage_summary();
echo $OUTPUT->heading(get_string('ocr_report_usage', 'local_moodle_proctor'), 4);

$usagemsg = get_string('ocr_report_usage_detail', 'local_moodle_proctor', (object) [
    'used' => $summary->used,
    'limit' => $summary->limit,
    'remaining' => $summary->remaining ?? '∞',
    'month' => $summary->monthlabel,
    'percent' => $summary->percent,
]);
$usagetype = ($summary->limit > 0 && $summary->used >= $summary->limit) ? 'error'
    : (($summary->limit > 0 && $summary->used >= $summary->alertthreshold) ? 'warning' : 'info');
echo $OUTPUT->notification($usagemsg, $usagetype);

$filters = [
    'all' => get_string('ocr_report_filter_all', 'local_moodle_proctor'),
    'test' => get_string('ocr_report_filter_test', 'local_moodle_proctor'),
    'enrollment' => get_string('ocr_report_filter_enrollment', 'local_moodle_proctor'),
];
echo html_writer::start_div('mb-3');
foreach ($filters as $key => $label) {
    $class = ($filter === $key) ? 'btn btn-primary me-1 mb-1' : 'btn btn-outline-secondary me-1 mb-1';
    echo html_writer::link(
        new moodle_url('/local/moodle_proctor/ocr_report.php', ['filter' => $key]),
        $label,
        ['class' => $class]
    );
}
echo html_writer::end_div();

$params = ['since' => ocr_usage_manager::month_start()];
$where = 'timecreated >= :since';
if ($filter === 'test') {
    $where .= ' AND istest = 1';
} else if ($filter === 'enrollment') {
    $where .= ' AND istest = 0';
}

$total = $DB->count_records_select('local_moodle_proctor_ocr_log', $where, $params);
$logs = $DB->get_records_select(
    'local_moodle_proctor_ocr_log',
    $where,
    $params,
    'timecreated DESC',
    '*',
    $page * $perpage,
    $perpage
);

$table = new html_table();
$table->head = [
    get_string('ocr_report_col_date', 'local_moodle_proctor'),
    get_string('ocr_report_col_user', 'local_moodle_proctor'),
    get_string('ocr_report_col_course', 'local_moodle_proctor'),
    get_string('ocr_report_col_type', 'local_moodle_proctor'),
    get_string('ocr_report_col_rut', 'local_moodle_proctor'),
    get_string('ocr_report_col_result', 'local_moodle_proctor'),
    get_string('ocr_report_col_actions', 'local_moodle_proctor'),
];
$table->attributes['class'] = 'generaltable';

foreach ($logs as $log) {
    $user = core_user::get_user($log->userid, '*', MUST_EXIST);
    $courselabel = '-';
    if ((int) $log->courseid > 0) {
        $course = get_course($log->courseid, false, IGNORE_MISSING);
        $courselabel = $course ? format_string($course->shortname) : ('#' . $log->courseid);
    }
    $typelabel = !empty($log->istest)
        ? get_string('ocr_report_type_test', 'local_moodle_proctor')
        : get_string('ocr_report_type_enrollment', 'local_moodle_proctor');
    $result = !empty($log->success)
        ? html_writer::tag('span', get_string('ocr_report_ok', 'local_moodle_proctor'), ['class' => 'text-success'])
        : html_writer::tag('span', s($log->errormsg ?: get_string('no')), ['class' => 'text-danger']);

    $actions = html_writer::link(
        new moodle_url('/local/moodle_proctor/ocr_log.php', ['id' => $log->id]),
        get_string('ocr_report_view', 'local_moodle_proctor'),
        ['class' => 'btn btn-sm btn-secondary me-1']
    );
    if (!empty($log->imagerelpath)) {
        $actions .= html_writer::link(
            new moodle_url('/local/moodle_proctor/serve_ocr.php', ['id' => $log->id]),
            get_string('ocr_report_image', 'local_moodle_proctor'),
            ['class' => 'btn btn-sm btn-outline-secondary', 'target' => '_blank']
        );
    }

    $row = new html_table_row();
    $row->cells = [
        userdate($log->timecreated),
        fullname($user),
        $courselabel,
        $typelabel,
        s($log->rut ?: '-'),
        $result,
        $actions,
    ];
    $table->data[] = $row;
}

if (empty($table->data)) {
    echo $OUTPUT->notification(get_string('ocr_report_empty', 'local_moodle_proctor'), 'info');
} else {
    echo html_writer::table($table);
    echo $OUTPUT->paging_bar(
        $total,
        $page,
        $perpage,
        new moodle_url('/local/moodle_proctor/ocr_report.php', ['filter' => $filter])
    );
}

echo html_writer::tag(
    'p',
    html_writer::link(
        new moodle_url('/local/moodle_proctor/vision_test.php'),
        get_string('vision_test_button', 'local_moodle_proctor')
    )
    . ' | '
    . html_writer::link(
        new moodle_url('/admin/settings.php', ['section' => 'local_moodle_proctor_settings']),
        get_string('settings_install', 'local_moodle_proctor')
    )
);

echo $OUTPUT->footer();
