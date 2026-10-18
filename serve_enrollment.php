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
 * Serves enrollment images to authorised users.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');

use local_moodle_proctor\enrollment_manager;
use local_moodle_proctor\storage_manager;

require_login();

$id = required_param('id', PARAM_INT);
$type = required_param('type', PARAM_ALPHA);
$step = optional_param('step', '', PARAM_ALPHANUM);

if (!in_array($type, ['face', 'id', 'liveness'], true)) {
    throw new moodle_exception('invalidparameter', 'error');
}

$enroll = $DB->get_record('local_moodle_proctor_enroll', ['id' => $id], '*', MUST_EXIST);
$context = $enroll->courseid
    ? context_course::instance($enroll->courseid)
    : context_system::instance();

if ((int) $enroll->userid !== (int) $USER->id) {
    require_capability('local/moodle_proctor:viewreports', $context);
}

$storage = new storage_manager();
if ($type === 'liveness') {
    // Path is derived from the whitelisted step, never read from stored JSON.
    if (!in_array($step, enrollment_manager::liveness_photo_steps($enroll), true)) {
        throw new moodle_exception('filenotfound', 'error');
    }
    $relpath = $storage->enrollment_liveness_path((int) $enroll->userid, (int) $enroll->courseid, $step);
} else {
    $relpath = $type === 'id' ? $enroll->idphotopath : $enroll->photopath;
}
if ($relpath === '') {
    throw new moodle_exception('filenotfound', 'error');
}

$data = $storage->read_file($relpath);
if ($data === null) {
    throw new moodle_exception('filenotfound', 'error');
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . strlen($data));
header('Cache-Control: private, max-age=3600');
echo $data;
exit;
