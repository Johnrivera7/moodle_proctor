<?php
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
