<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

/**
 * Logs proctoring incidents.
 */
class incident_logger {

    public const SEVERITY_INFO = 'info';
    public const SEVERITY_WARNING = 'warning';
    public const SEVERITY_CRITICAL = 'critical';

    /**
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
     * @param int $sessionid
     * @return array
     */
    public function get_for_session(int $sessionid): array {
        global $DB;
        return $DB->get_records('local_moodle_proctor_incident', ['sessionid' => $sessionid], 'timecreated ASC');
    }
}
