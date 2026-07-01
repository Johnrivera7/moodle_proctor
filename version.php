<?php
// This file is part of Moodle - http://moodle.org/
//
// Moodle is free software: you can redistribute it and/or modify
// it under the terms of the GNU General Public License as published by
// the Free Software Foundation, either version 3 of the License, or
// (at your option) any later version.

defined('MOODLE_INTERNAL') || die();

/**
 * Plugin version and dependencies.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
$plugin->component   = 'local_moodle_proctor';
$plugin->version     = 2026062594;
$plugin->requires    = 2025041400; // Moodle 5.0.
$plugin->supported   = [500, 501]; // Moodle 5.0 – 5.1.
$plugin->maturity    = MATURITY_STABLE;
$plugin->release     = '1.5.7-moodle50';
$plugin->dependencies = [];
