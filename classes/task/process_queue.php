<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor\task;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../lib.php');

use local_moodle_proctor\analysis_processor;
use local_moodle_proctor\python_runner;
use local_moodle_proctor\queue_monitor;
use local_moodle_proctor\storage_manager;

/**
 * Scheduled task: process analysis_queue jobs with embedded Python (proc_open).
 */
class process_queue extends \core\task\scheduled_task {

    /**
     * @return string
     */
    public function get_name(): string {
        return get_string('task_process_queue', 'local_moodle_proctor');
    }

    /**
     * Scan analysis_queue/, run face_counter.py per job via python_runner.
     */
    public function execute(): void {
        global $DB;

        $config = local_moodle_proctor_get_config();

        if (empty($config->pythonenabled) || empty($config->enablefaceanalysis)) {
            return;
        }

        if (empty($config->embeddedpython)) {
            mtrace('Moodle Proctor: embedded Python disabled — use external worker or enable embedded mode.');
            return;
        }

        $storage = new storage_manager();
        if (!$storage->is_ready()) {
            mtrace('Moodle Proctor: storage not ready for queue processing.');
            return;
        }

        $venv = python_runner::ensure_venv();
        if (!$venv['ok']) {
            mtrace('Moodle Proctor: ' . $venv['message']);
            return;
        }

        $queuedir = $storage->absolute_path('analysis_queue');
        if (!is_dir($queuedir)) {
            return;
        }

        $jobs = glob($queuedir . '/job_*.json');
        if ($jobs === false || $jobs === []) {
            return;
        }

        sort($jobs);
        $processed = 0;
        $basepath = $storage->get_basepath();

        foreach ($jobs as $jobpath) {
            if ($processed >= python_runner::MAX_JOBS_PER_RUN) {
                break;
            }

            if (!python_runner::validate_job_path($jobpath, $basepath)) {
                mtrace('Moodle Proctor: skipping invalid job path.');
                continue;
            }

            $run = python_runner::run_job($jobpath, $basepath);
            if ($run['success']) {
                mtrace('Moodle Proctor: processed snapshot ' . $run['snapshotid']);
                $jobrecord = $DB->get_record('local_moodle_proctor_analysis', [
                    'snapshotid' => $run['snapshotid'],
                    'status' => 'pending',
                ]);
                if ($jobrecord) {
                    $resultpath = $storage->absolute_path($jobrecord->resultpath);
                    if (is_file($resultpath)) {
                        $data = json_decode(file_get_contents($resultpath), true);
                        if (is_array($data)) {
                            analysis_processor::import_result((int) $run['snapshotid'], $data, $jobrecord);
                        }
                    }
                }
                $processed++;
            } else {
                mtrace('Moodle Proctor: job failed snapshot ' . $run['snapshotid']
                    . ' exit=' . $run['exitcode'] . ' ' . $run['stderr']);
            }
        }

        if ($processed > 0) {
            mtrace('Moodle Proctor: embedded Python processed ' . $processed . ' job(s).');
        }

        queue_monitor::check_and_notify($storage);
    }
}
