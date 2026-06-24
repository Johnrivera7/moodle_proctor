<?php
// This file is part of Moodle - http://moodle.org/
//
// @package    local_moodle_proctor
// @copyright  2026 John Rivera
// @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later

namespace local_moodle_proctor;

defined('MOODLE_INTERNAL') || die();

/**
 * Escribe la ruta de almacenamiento resuelta para que el worker Python la lea sin configuración duplicada.
 */
class worker_config_sync {

    public const DEFAULT_CONFIG_PATH = '/var/lib/moodle_proctor/worker.json';

    /**
     * @return string
     */
    public static function config_file_path(): string {
        $path = (string) get_config('local_moodle_proctor', 'workerconfigpath');
        if ($path === '') {
            $path = self::DEFAULT_CONFIG_PATH;
        }
        return $path;
    }

    /**
     * @return array{ok: bool, path: string, message: string, storage: string}
     */
    public static function sync(): array {
        global $CFG;

        $resolved = local_moodle_proctor_resolve_storage_path(
            (string) get_config('local_moodle_proctor', 'storagepath') ?: '/mnt/storage/{moodlehost}'
        );

        if ($resolved === '') {
            return [
                'ok' => false,
                'path' => self::config_file_path(),
                'message' => get_string('worker_config_empty', 'local_moodle_proctor'),
                'storage' => '',
            ];
        }

        $payload = [
            'storage' => $resolved,
            'storage_template' => (string) get_config('local_moodle_proctor', 'storagepath'),
            'wwwroot' => $CFG->wwwroot,
            'updated' => time(),
        ];

        $path = self::config_file_path();
        $dir = dirname($path);
        if (!is_dir($dir) && !@mkdir($dir, 0770, true) && !is_dir($dir)) {
            return [
                'ok' => false,
                'path' => $path,
                'message' => get_string('worker_config_dirfailed', 'local_moodle_proctor', $dir),
                'storage' => $resolved,
            ];
        }

        $json = json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
        $written = @file_put_contents($path, $json . "\n");
        if ($written === false) {
            return [
                'ok' => false,
                'path' => $path,
                'message' => get_string('worker_config_writefailed', 'local_moodle_proctor', $path),
                'storage' => $resolved,
            ];
        }

        @chmod($path, 0660);

        return [
            'ok' => true,
            'path' => $path,
            'message' => get_string('worker_config_ok', 'local_moodle_proctor', (object) [
                'path' => $path,
                'storage' => $resolved,
            ]),
            'storage' => $resolved,
        ];
    }

    /**
     * @return string HTML for admin settings page.
     */
    public static function status_html(): string {
        $result = self::sync();
        if ($result['ok']) {
            return $result['message'];
        }
        return get_string('worker_config_fail', 'local_moodle_proctor', (object) [
            'path' => $result['path'],
            'error' => $result['message'],
        ]);
    }
}
