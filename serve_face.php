<?php
require_once(__DIR__ . '/../../config.php');

use local_moodle_proctor\storage_manager;

require_login();

$logid = required_param('id', PARAM_INT);
$which = optional_param('which', 'target', PARAM_ALPHA);

$log = $DB->get_record('local_moodle_proctor_facematch', ['id' => $logid], '*', MUST_EXIST);

// Admins with manage, or teachers with viewreports on the record's course.
$allowed = has_capability('local/moodle_proctor:manage', context_system::instance());
if (!$allowed && (int) $log->courseid > 0) {
    $allowed = has_capability('local/moodle_proctor:viewreports', context_course::instance($log->courseid));
}
if (!$allowed) {
    require_capability('local/moodle_proctor:manage', context_system::instance());
}

$relpath = ($which === 'source') ? $log->sourceimg : $log->targetimg;
if (empty($relpath)) {
    throw new moodle_exception('filenotfound', 'error');
}

$storage = new storage_manager();
$data = $storage->read_file($relpath);
if ($data === null) {
    throw new moodle_exception('filenotfound', 'error');
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . strlen($data));
header('Cache-Control: private, max-age=3600');
echo $data;
exit;
