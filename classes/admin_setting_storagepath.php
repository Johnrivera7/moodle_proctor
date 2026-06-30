<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

require_once(__DIR__ . '/../lib.php');

/**
 * Storage path setting with resolved-path preview and worker.json sync on save.
 */
class admin_setting_storagepath extends \admin_setting_configtext {

    /**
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

    /**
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
