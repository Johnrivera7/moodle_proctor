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

namespace local_moodle_proctor\task;

use local_moodle_proctor\analysis_processor;
use local_moodle_proctor\python_runner;
use local_moodle_proctor\queue_monitor;
use local_moodle_proctor\storage_manager;

/**
 * Reads Python analysis result JSON files and updates snapshots.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class process_analysis_results extends \core\task\scheduled_task {
    /**
     * Task name shown in the admin UI.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_process_analysis', 'local_moodle_proctor');
    }

    /**
     * Read Python analysis result files and update the snapshots.
     */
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
