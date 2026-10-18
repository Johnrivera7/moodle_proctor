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
 * Escribe la ruta de almacenamiento resuelta para que el worker Python la lea sin configuración duplicada.
 *
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class worker_config_sync {
    /** @var string Default path of the worker.json file. */
    public const DEFAULT_CONFIG_PATH = '/var/lib/moodle_proctor/worker.json';

    /**
     * Path of the worker.json file shared with the Python worker.
     *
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
     * Write the resolved storage path to worker.json.
     *
     * @return array{ok: bool, path: string, message: string, storage: string}
     */
    public static function sync(): array {
        global $CFG;

        $resolved = local_moodle_proctor_resolve_storage_path(
            local_moodle_proctor_get_storage_template()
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
     * Result of syncing worker.json, for the admin settings page.
     *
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
