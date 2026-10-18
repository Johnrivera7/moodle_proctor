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
 * Serves proctoring snapshots to authorised users.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

require_login();

$snapid = required_param('snap', PARAM_INT);
$snap = $DB->get_record('local_moodle_proctor_snapshot', ['id' => $snapid], '*', MUST_EXIST);
$session = $DB->get_record('local_moodle_proctor_session', ['id' => $snap->sessionid], '*', MUST_EXIST);
$context = context_course::instance($session->courseid);

if ((int) $session->userid !== (int) $USER->id) {
    require_capability('local/moodle_proctor:viewreports', $context);
}

$storage = new \local_moodle_proctor\storage_manager();
$data = $storage->read_file($snap->filepath);
if ($data === null) {
    throw new moodle_exception('filenotfound', 'error');
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . strlen($data));
header('Cache-Control: private, max-age=3600');
echo $data;
exit;
