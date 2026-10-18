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

namespace local_moodle_proctor;

/**
 * Logs proctoring incidents.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class incident_logger {
    /** @var string Informational incident. */
    public const SEVERITY_INFO = 'info';
    /** @var string Warning incident. */
    public const SEVERITY_WARNING = 'warning';
    /** @var string Critical incident. */
    public const SEVERITY_CRITICAL = 'critical';

    /**
     * Record an incident and increment the session incident counter.
     *
     * @param int $sessionid
     * @param string $type
     * @param string $severity
     * @param string $detail
     * @return \stdClass
     */
    public function log(int $sessionid, string $type, string $severity = self::SEVERITY_WARNING, string $detail = ''): \stdClass {
        global $DB;

        $record = (object) [
            'sessionid' => $sessionid,
            'type' => $type,
            'severity' => $severity,
            'detail' => $detail,
            'timecreated' => time(),
        ];
        $record->id = $DB->insert_record('local_moodle_proctor_incident', $record);

        $DB->execute(
            'UPDATE {local_moodle_proctor_session} SET incidentcount = incidentcount + 1, timemodified = ? WHERE id = ?',
            [time(), $sessionid]
        );

        return $record;
    }

    /**
     * Incidents of a session, oldest first.
     *
     * @param int $sessionid
     * @return array
     */
    public function get_for_session(int $sessionid): array {
        global $DB;
        return $DB->get_records('local_moodle_proctor_incident', ['sessionid' => $sessionid], 'timecreated ASC');
    }
}
