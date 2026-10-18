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
 * Browser extension install and status page.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

require_login();

$courseid = optional_param('courseid', 0, PARAM_INT);
$context = $courseid ? context_course::instance($courseid) : context_system::instance();

if ($courseid) {
    require_course_login($courseid);
} else {
    require_capability('local/moodle_proctor:enroll', $context);
}

$config = local_moodle_proctor_get_config();
$storeurl = trim((string) ($config->extensionstoreurl ?? ''));
$crxurl = trim((string) ($config->extensioncrxurl ?? ''));
$githubzip = 'https://github.com/Johnrivera7/moodle_proctor_extension/archive/refs/heads/MOODLE_53.zip';

$PAGE->set_url(new moodle_url('/local/moodle_proctor/extension_install.php', ['courseid' => $courseid]));
$PAGE->set_context($context);
$PAGE->set_title(get_string('extension_install_title', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('extension_install_heading', 'local_moodle_proctor'));
$PAGE->requires->js_call_amd('local_moodle_proctor/extension_install', 'init');

$data = (object) [
    'hasstoreurl' => !empty($storeurl),
    'storeurl' => $storeurl,
    'hascrxurl' => !empty($crxurl),
    'crxurl' => $crxurl,
    'githubzip' => $githubzip,
    'courseid' => $courseid,
    'backurl' => $courseid
        ? (new moodle_url('/course/view.php', ['id' => $courseid]))->out(false)
        : (new moodle_url('/'))->out(false),
];

echo $OUTPUT->header();
echo $OUTPUT->render_from_template('local_moodle_proctor/extension_install', $data);
echo $OUTPUT->footer();
