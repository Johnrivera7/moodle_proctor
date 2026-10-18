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
 * Tests for python_runner path and payload validation.
 *
 * @covers \local_moodle_proctor\python_runner
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */
class python_runner_test extends \advanced_testcase {
    /**
     * Job paths must live under storage and match job_{id}.json.
     */
    public function test_validate_job_path(): void {
        global $CFG;

        $storage = $CFG->dataroot . '/phpunit_proctor_storage';
        @mkdir($storage . '/analysis_queue', 0777, true);

        $valid = $storage . '/analysis_queue/job_42.json';
        file_put_contents($valid, '{}');

        $this->assertTrue(python_runner::validate_job_path($valid, $storage));
        $this->assertFalse(python_runner::validate_job_path('/etc/passwd', $storage));
        $this->assertFalse(python_runner::validate_job_path($storage . '/analysis_queue/evil.json', $storage));
        $this->assertFalse(python_runner::validate_job_path($storage . '/analysis_queue/job_0.json', $storage));

        @unlink($valid);
        @rmdir($storage . '/analysis_queue');
        @rmdir($storage);
    }

    /**
     * Result JSON must include matching snapshotid and numeric face_count.
     */
    public function test_validate_result_payload(): void {
        $valid = [
            'snapshotid' => 42,
            'face_count' => 1,
            'alert' => false,
            'processed' => time(),
        ];
        $this->assertTrue(python_runner::validate_result_payload($valid, 42));
        $this->assertFalse(python_runner::validate_result_payload($valid, 99));
        $this->assertFalse(python_runner::validate_result_payload(['face_count' => 1], 42));
    }
}
