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
 * Serves violation evidence images to authorised users.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

/**
 * Evidence image of an academic integrity violation (course staff only).
 */
require_once(__DIR__ . '/../../config.php');

use local_moodle_proctor\storage_manager;

require_login();

$id = required_param('id', PARAM_INT);
$violation = $DB->get_record('local_moodle_proctor_violation', ['id' => $id], '*', MUST_EXIST);
require_capability('local/moodle_proctor:viewreports', context_course::instance((int) $violation->courseid));

$storage = new storage_manager();
$data = !empty($violation->evidencepath) ? $storage->read_file($violation->evidencepath) : null;
if ($data === null) {
    throw new moodle_exception('filenotfound', 'error');
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . strlen($data));
header('Cache-Control: private, max-age=3600');
echo $data;
exit;
