<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

/**
 * Evidence image of an academic integrity violation (course staff only).
 */
require_once(__DIR__ . '/bootstrap.php');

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
