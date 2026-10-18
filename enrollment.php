<?php
// This file is part of Moodle - https://moodle.org/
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

/**
 * Identity enrollment page for students.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera <https://github.com/Johnrivera7>
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/../../config.php');
require_once(__DIR__ . '/lib.php');

use local_moodle_proctor\enrollment_manager;
use local_moodle_proctor\profile_rut_manager;
use local_moodle_proctor\rut_helper;

require_login();

$courseid = optional_param('courseid', 0, PARAM_INT);
$returnurl = optional_param('returnurl', '', PARAM_LOCALURL);
$context = $courseid ? context_course::instance($courseid) : context_system::instance();
require_capability('local/moodle_proctor:enroll', $context);

if ($courseid) {
    require_course_login($courseid);
}

$PAGE->set_url(new moodle_url('/local/moodle_proctor/enrollment.php', array_filter([
    'courseid' => $courseid,
    'returnurl' => $returnurl ?: null,
])));
$PAGE->set_context($context);
$PAGE->set_title(get_string('enrollment_title', 'local_moodle_proctor'));
$PAGE->set_heading(get_string('enrollment_heading', 'local_moodle_proctor'));
$PAGE->requires->css('/local/moodle_proctor/styles/identity.css?v=' . filemtime(__DIR__ . '/styles/identity.css'));

$config = local_moodle_proctor_get_config();
$manager = new enrollment_manager();
$existing = $manager->get($USER->id, $courseid);
$complete = $existing && $manager->is_complete($USER->id, $courseid);

profile_rut_manager::ensure_field();
$profilerut = profile_rut_manager::get_user_rut((int) $USER->id);
$profilerutdisplay = $profilerut !== '' ? rut_helper::format_display($profilerut) : '';

$validatedreturnurl = '';
if ($returnurl !== '') {
    $returnurlparsed = new moodle_url($returnurl);
    if ($returnurlparsed->out(false) !== (new moodle_url('/'))->out(false)) {
        $validatedreturnurl = $returnurlparsed->out(false);
    }
}

$initconfig = [
    'courseid' => $courseid,
    'returnurl' => $validatedreturnurl,
    'profilerut' => $profilerut,
    'profilerutdisplay' => $profilerutdisplay,
    'comparerut' => !empty($config->comparerutprofile),
    'syncrut' => !empty($config->syncrutfromid),
    'requirerut' => !empty($config->requirerutprofile),
    'tesseractbase' => (new moodle_url('/local/moodle_proctor/thirdparty/tesseract/'))->out(false),
    'html5qrbase' => (new moodle_url('/local/moodle_proctor/thirdparty/html5-qrcode/'))->out(false),
    'zxingbase' => (new moodle_url('/local/moodle_proctor/thirdparty/zxing/'))->out(false),
    'mediapipebase' => (new moodle_url('/local/moodle_proctor/thirdparty/mediapipe/'))->out(false),
    'serverocr' => \local_moodle_proctor\id_ocr_runner::is_ready(),
    // Back of the card (birthplace, profession, MRZ) is read with Cloud Vision only.
    'visionback' => \local_moodle_proctor\google_vision_ocr::is_configured(),
    'idocrdebug' => !empty($config->idocrdebug),
    'blockexpiredid' => !empty($config->blockexpiredid),
    'strexpired' => get_string('identity_id_expired_short', 'local_moodle_proctor'),
    // Any server engine (local SFace, Rekognition or hybrid) decides the face match.
    'servermatch' => \local_moodle_proctor\face_matcher::available(),
    'facematchthreshold' => (int) ($config->facematchthreshold ?? 36),
    'rekognitionthreshold' => (int) ($config->rekognitionthreshold ?? 80),
];

$PAGE->requires->js_call_amd('local_moodle_proctor/identity_verification', 'init', [$initconfig]);

echo $OUTPUT->header();

if ($complete) {
    echo $OUTPUT->notification(get_string('enrollment_complete', 'local_moodle_proctor'), 'success');
    if ($validatedreturnurl !== '') {
        echo $OUTPUT->continue_button($validatedreturnurl);
    }
}

$data = (object) [
    'complete' => $complete,
    'consenttext' => format_text(
        $config->consenttext ?: get_string('settings_consenttext_default', 'local_moodle_proctor'),
        FORMAT_HTML
    ),
    'courseid' => $courseid,
    'sesskey' => sesskey(),
    'hasprofilerut' => $profilerut !== '',
    'profilerutdisplay' => $profilerutdisplay,
];

echo $OUTPUT->render_from_template('local_moodle_proctor/enrollment', $data);

echo $OUTPUT->footer();
