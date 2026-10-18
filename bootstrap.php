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
// along with Moodle.  If not, see <http://www.gnu.org/licenses/>.

/**
 * Load Moodle config.php before the plugin page runs.
 *
 * A normal install lives at public/local/moodle_proctor, two levels under
 * public/config.php. PHP resolves __DIR__ to the real directory, so a symlink
 * makes ../../config.php point outside the Moodle tree.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$candidates = [];

if (!empty($_SERVER['DOCUMENT_ROOT'])) {
    $candidates[] = rtrim($_SERVER['DOCUMENT_ROOT'], '/\\') . '/config.php';
}

if (!empty($_SERVER['SCRIPT_FILENAME'])) {
    $candidates[] = dirname($_SERVER['SCRIPT_FILENAME'], 3) . '/config.php';
}

$candidates[] = dirname(__DIR__, 2) . '/config.php';

foreach ($candidates as $candidate) {
    if (is_file($candidate)) {
        require_once($candidate);
        return;
    }
}

throw new \RuntimeException('Could not find Moodle config.php for local_moodle_proctor.');
