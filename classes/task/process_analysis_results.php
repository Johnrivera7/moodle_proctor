<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor\task;

defined('MOODLE_INTERNAL') || die();

use local_moodle_proctor\incident_logger;
use local_moodle_proctor\storage_manager;

/**
 * Reads Python analysis result JSON files and updates snapshots.
 */
class process_analysis_results extends \core\task\scheduled_task {

    public function get_name(): string {
        return get_string('task_process_analysis', 'local_moodle_proctor');
    }

    public function execute(): void {
        global $DB;

        $storage = new storage_manager();
        if (!$storage->is_ready()) {
            return;
        }

        $pending = $DB->get_records('local_moodle_proctor_analysis', ['status' => 'pending'], 'timecreated ASC', '*', 0, 100);
        foreach ($pending as $job) {
            $resultpath = $storage->absolute_path($job->resultpath);
            if (!is_file($resultpath)) {
                continue;
            }

            $data = json_decode(file_get_contents($resultpath), true);
            if (!is_array($data)) {
                continue;
            }

            $facecount = (int) ($data['face_count'] ?? -1);
            $alert = !empty($data['alert']) ? 1 : 0;

            $snap = $DB->get_record('local_moodle_proctor_snapshot', ['id' => $job->snapshotid]);
            if ($snap) {
                $snap->facecount = $facecount;
                $snap->alert = $alert;
                $snap->analyzed = 1;
                $DB->update_record('local_moodle_proctor_snapshot', $snap);

                if ($alert && $facecount > 1) {
                    $logger = new incident_logger();
                    $logger->log(
                        (int) $snap->sessionid,
                        'multiple_faces',
                        incident_logger::SEVERITY_CRITICAL,
                        json_encode($data)
                    );
                }
            }

            $job->status = 'done';
            $job->timeprocessed = time();
            $DB->update_record('local_moodle_proctor_analysis', $job);
        }
    }
}
