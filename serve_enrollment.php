<?php
require_once(__DIR__ . '/../../config.php');

use local_moodle_proctor\storage_manager;

require_login();

$id = required_param('id', PARAM_INT);
$type = required_param('type', PARAM_ALPHA);

if (!in_array($type, ['face', 'id'], true)) {
    throw new moodle_exception('invalidparameter', 'error');
}

$enroll = $DB->get_record('local_moodle_proctor_enroll', ['id' => $id], '*', MUST_EXIST);
$context = $enroll->courseid
    ? context_course::instance($enroll->courseid)
    : context_system::instance();

if ((int) $enroll->userid !== (int) $USER->id) {
    require_capability('local/moodle_proctor:viewreports', $context);
}

$relpath = $type === 'id' ? $enroll->idphotopath : $enroll->photopath;
if ($relpath === '') {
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
