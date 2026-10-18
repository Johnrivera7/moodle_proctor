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
 * Proctoring session detail.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_moodle_proctor\incident_logger;
use local_moodle_proctor\storage_manager;

require_login();

$id = required_param('id', PARAM_INT);
$session = $DB->get_record('local_moodle_proctor_session', ['id' => $id], '*', MUST_EXIST);
$course = get_course($session->courseid);
$context = context_course::instance($session->courseid);

require_capability('local/moodle_proctor:viewreports', $context);
require_course_login($course);

$PAGE->set_url(new moodle_url('/local/moodle_proctor/session.php', ['id' => $id]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('session_heading', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('session_heading', 'local_moodle_proctor'));

$user = $DB->get_record('user', ['id' => $session->userid], '*', MUST_EXIST);
$quiz = $DB->get_record('quiz', ['id' => $session->quizid], '*', MUST_EXIST);

$logger = new incident_logger();
$incidents = $logger->get_for_session($id);
$snapshots = $DB->get_records('local_moodle_proctor_snapshot', ['sessionid' => $id], 'sequence ASC');
$storage = new storage_manager();

echo $OUTPUT->header();

echo $OUTPUT->heading(fullname($user) . ' — ' . format_string($quiz->name), 3);

echo html_writer::tag('p', get_string('reports_incidents', 'local_moodle_proctor') . ': ' . (int) $session->incidentcount);

echo $OUTPUT->heading(get_string('session_incidentlist', 'local_moodle_proctor'), 4);
if ($incidents) {
    $table = new html_table();
    $table->head = ['Type', 'Severity', 'Time', 'Detail'];
    foreach ($incidents as $inc) {
        $table->data[] = [
            s($inc->type),
            s($inc->severity),
            userdate($inc->timecreated),
            s($inc->detail),
        ];
    }
    echo html_writer::table($table);
} else {
    echo $OUTPUT->notification(get_string('session_no_incidents', 'local_moodle_proctor'), 'info');
}

echo $OUTPUT->heading(get_string('session_snapshots', 'local_moodle_proctor'), 4);
if ($snapshots) {
    echo html_writer::start_div('proctor-snapshot-grid d-flex flex-wrap gap-2');
    foreach ($snapshots as $snap) {
        $full = $storage->absolute_path($snap->filepath);
        if (is_file($full)) {
            $url = moodle_url::make_file_url('/local/moodle_proctor/serve.php', 'snap=' . $snap->id);
            // Use direct serve endpoint.
            $serveurl = new moodle_url('/local/moodle_proctor/serve.php', ['snap' => $snap->id]);
            $label = '#' . $snap->sequence;
            if ((int) $snap->facecount >= 0) {
                $label .= ' (' . $snap->facecount . ' faces)';
            }
            if ($snap->alert) {
                $label .= ' ⚠';
            }
            echo html_writer::div(
                html_writer::empty_tag('img', [
                    'src' => $serveurl->out(false),
                    'alt' => $label,
                    'width' => 160,
                    'class' => $snap->alert ? 'border border-danger' : '',
                ]) . html_writer::tag('small', $label, ['class' => 'd-block text-center']),
                'proctor-snap-item'
            );
        }
    }
    echo html_writer::end_div();
}

echo $OUTPUT->footer();
