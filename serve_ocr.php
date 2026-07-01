<?php
require_once(__DIR__ . '/../../config.php');

use local_moodle_proctor\ocr_usage_manager;
use local_moodle_proctor\storage_manager;

require_login();
$context = context_system::instance();
require_capability('local/moodle_proctor:manage', $context);

$logid = required_param('id', PARAM_INT);

$log = $DB->get_record('local_moodle_proctor_ocr_log', ['id' => $logid], '*', MUST_EXIST);
if (empty($log->imagerelpath)) {
    throw new moodle_exception('filenotfound', 'error');
}

$storage = new storage_manager();
$data = $storage->read_file($log->imagerelpath);
if ($data === null) {
    throw new moodle_exception('filenotfound', 'error');
}

header('Content-Type: image/jpeg');
header('Content-Length: ' . strlen($data));
header('Cache-Control: private, max-age=3600');
echo $data;
exit;
