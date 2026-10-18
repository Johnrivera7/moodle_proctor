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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../../lib.php');

use local_moodle_proctor\storage_manager;

/**
 * Deletes old snapshot files based on retention policy.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class cleanup_old_files extends \core\task\scheduled_task {
    /**
     * Task name shown in the admin UI.
     *
     * @return string
     */
    public function get_name(): string {
        return get_string('task_cleanup', 'local_moodle_proctor');
    }

    /**
     * Delete snapshots, sessions and incidents older than the retention period.
     */
    public function execute(): void {
        global $DB;

        $config = local_moodle_proctor_get_config();
        $days = max(1, (int) $config->retentiondays);
        $cutoff = time() - ($days * DAYSECS);

        $storage = new storage_manager();
        if (!$storage->is_ready()) {
            return;
        }

        $oldsnapshots = $DB->get_records_select(
            'local_moodle_proctor_snapshot',
            'timecreated < ?',
            [$cutoff],
            '',
            'id, filepath, sessionid'
        );

        foreach ($oldsnapshots as $snap) {
            // Incidents belong to the session and go with it below, not with each old snapshot.
            $storage->delete_file($snap->filepath);
            $DB->delete_records('local_moodle_proctor_analysis', ['snapshotid' => $snap->id]);
            $DB->delete_records('local_moodle_proctor_snapshot', ['id' => $snap->id]);
        }

        // Finished sessions past retention, and abandoned ones (never finished) started before it.
        // Integrity violations and their evidence are history and are kept (privacy deletion removes them).
        $oldsessions = $DB->get_records_select(
            'local_moodle_proctor_session',
            '(timefinished > 0 AND timefinished < ?) OR (timefinished = 0 AND timestarted < ?)',
            [$cutoff, $cutoff]
        );
        foreach ($oldsessions as $session) {
            $DB->delete_records('local_moodle_proctor_incident', ['sessionid' => $session->id]);
            $DB->delete_records('local_moodle_proctor_session', ['id' => $session->id]);
        }
    }
}
