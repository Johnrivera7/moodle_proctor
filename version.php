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
$plugin->version     = 2026101702;
$plugin->requires    = 2026100500; // Moodle 5.3.
$plugin->supported   = [503, 503]; // Moodle 5.3.
$plugin->maturity    = MATURITY_STABLE;
$plugin->release     = '1.7.0-moodle53';
$plugin->dependencies = [];
