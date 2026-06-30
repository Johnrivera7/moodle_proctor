<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor\task;

defined('MOODLE_INTERNAL') || die();

use local_moodle_proctor\analysis_processor;
use local_moodle_proctor\python_runner;
use local_moodle_proctor\queue_monitor;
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

        queue_monitor::check_and_notify($storage);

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

            analysis_processor::import_result((int) $job->snapshotid, $data, $job);
        }
    }
}
