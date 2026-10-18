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
 * Server-side Python face engine test page.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_moodle_proctor\python_runner;

require_login();
require_capability('local/moodle_proctor:manage', context_system::instance());

@set_time_limit(1260);

$PAGE->set_url(new moodle_url('/local/moodle_proctor/python_test.php'));
$PAGE->set_context(context_system::instance());
$PAGE->set_title(get_string('python_test_heading', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('python_test_heading', 'local_moodle_proctor'));

echo $OUTPUT->header();

$result = python_runner::run_diagnostic();
$type = $result['ok'] ? 'success' : 'error';
echo $OUTPUT->notification($result['message'], $type);

if (!empty($result['detail'])) {
    echo html_writer::tag('pre', s($result['detail']), ['class' => 'p-3 bg-light border rounded small']);
}

echo html_writer::tag('p', get_string('python_test_help', 'local_moodle_proctor'));
echo html_writer::link(
    new moodle_url('/admin/settings.php', ['section' => 'local_moodle_proctor_settings']),
    get_string('settings_install', 'local_moodle_proctor')
);
echo ' | ';
echo html_writer::link(
    new moodle_url('/local/moodle_proctor/sandbox.php'),
    get_string('sandbox_menu', 'local_moodle_proctor')
);

echo $OUTPUT->footer();
