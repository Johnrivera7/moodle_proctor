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

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Storage path setting with resolved-path preview and worker.json sync on save.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class admin_setting_storagepath extends \admin_setting_configtext {
    // phpcs:disable Generic.CodeAnalysis.UselessOverridingMethod.Found
    /**
     * Create the setting, defaulting the parameter type to PARAM_PATH.
     *
     * Not a useless override: the parent defaults $paramtype to PARAM_RAW.
     *
     * @param string $name
     * @param string $visiblename
     * @param string $description
     * @param mixed $defaultsetting
     * @param mixed $paramtype
     * @param mixed $size
     */
    public function __construct($name, $visiblename, $description, $defaultsetting, $paramtype = PARAM_PATH, $size = null) {
        parent::__construct($name, $visiblename, $description, $defaultsetting, $paramtype, $size);
    }
    // phpcs:enable

    /**
     * Save the setting and regenerate worker.json when the save succeeds.
     *
     * @param mixed $data
     * @return string
     */
    public function write_setting($data) {
        $result = parent::write_setting($data);
        if ($result !== '') {
            return $result;
        }
        worker_config_sync::sync();
        return '';
    }

    /**
     * Render the setting input followed by a preview of the resolved storage path.
     *
     * @param mixed $data
     * @param string $query
     * @return string
     */
    public function output_html($data, $query = ''): string {
        global $CFG;

        $html = parent::output_html($data, $query);

        $template = ($data !== null && $data !== '') ? (string) $data : (string) $this->get_defaultsetting();
        if ($template === '') {
            $template = local_moodle_proctor_default_storage_template();
        }

        $resolved = local_moodle_proctor_resolve_storage_path($template);
        $host = parse_url($CFG->wwwroot, PHP_URL_HOST) ?: 'localhost';

        $html .= \html_writer::div(
            get_string('storage_template_preview', 'local_moodle_proctor', (object) [
                'resolved' => $resolved,
                'host' => $host,
            ]),
            'form-text text-muted mt-1'
        );

        return $html;
    }
}
