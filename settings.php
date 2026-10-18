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

defined('MOODLE_INTERNAL') || die();

/**
 * Admin settings.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

require_once(__DIR__ . '/lib.php');

if ($hassiteconfig) {
    if (!$ADMIN->locate('local_moodle_proctor_reports')) {
        $ADMIN->add('reports', new admin_externalpage(
            'local_moodle_proctor_reports',
            get_string('reportsmenu', 'local_moodle_proctor'),
            new moodle_url('/local/moodle_proctor/reports.php'),
            'local/moodle_proctor:manage'
        ));
    }

    if (!$ADMIN->locate('local_moodle_proctor_enrollments')) {
        $ADMIN->add('reports', new admin_externalpage(
            'local_moodle_proctor_enrollments',
            get_string('enrollments_menu', 'local_moodle_proctor'),
            new moodle_url('/local/moodle_proctor/enrollments.php'),
            'local/moodle_proctor:manage'
        ));
    }

    if (!$ADMIN->locate('local_moodle_proctor_sandbox')) {
        $ADMIN->add('reports', new admin_externalpage(
            'local_moodle_proctor_sandbox',
            get_string('sandbox_menu', 'local_moodle_proctor'),
            new moodle_url('/local/moodle_proctor/sandbox.php'),
            'local/moodle_proctor:manage'
        ));
    }

    if (!$ADMIN->locate('local_moodle_proctor_ocr_report')) {
        $ADMIN->add('reports', new admin_externalpage(
            'local_moodle_proctor_ocr_report',
            get_string('ocr_report_title', 'local_moodle_proctor'),
            new moodle_url('/local/moodle_proctor/ocr_report.php'),
            'local/moodle_proctor:manage'
        ));
    }

    $settings = new admin_settingpage('local_moodle_proctor_settings', get_string('pluginname', 'local_moodle_proctor'));

    local_moodle_proctor_add_author_settings(
        $settings,
        'local_moodle_proctor',
        'https://github.com/Johnrivera7/moodle_proctor'
    );

    $settings->add(new admin_setting_heading(
        'local_moodle_proctor/install_heading',
        get_string('settings_install', 'local_moodle_proctor'),
        get_string('settings_install_desc', 'local_moodle_proctor')
    ));

        $settings->add(new admin_setting_description(
            'local_moodle_proctor/install_status',
            get_string('settings_install_status', 'local_moodle_proctor'),
            \local_moodle_proctor\install_checker::status_html()
        ));

        $pytesturl = new moodle_url('/local/moodle_proctor/python_test.php');
        $pythontesthtml = html_writer::link(
            $pytesturl,
            get_string('python_test_button', 'local_moodle_proctor'),
            ['class' => 'btn btn-primary me-2 mb-2']
        );
        $pythontesthtml .= html_writer::tag(
            'p',
            get_string('python_test_help', 'local_moodle_proctor'),
            ['class' => 'text-muted small mb-0']
        );
        $settings->add(new admin_setting_description(
            'local_moodle_proctor/install_python_test',
            get_string('python_test_heading', 'local_moodle_proctor'),
            $pythontesthtml
        ));

        $sandboxurl = new moodle_url('/local/moodle_proctor/sandbox.php');
        $enrollurl = new moodle_url('/local/moodle_proctor/enrollment.php');
        $settings->add(new admin_setting_description(
            'local_moodle_proctor/install_links',
            get_string('settings_install_links', 'local_moodle_proctor'),
            get_string('settings_install_links_desc', 'local_moodle_proctor', (object) [
                'sandboxurl' => $sandboxurl->out(false),
                'enrollurl' => $enrollurl->out(false),
                'pythontesturl' => $pytesturl->out(false),
            ])
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/storage_heading',
            get_string('settings_storage', 'local_moodle_proctor'),
            get_string('settings_storage_desc', 'local_moodle_proctor')
        ));

        global $CFG;

        $settings->add(new \local_moodle_proctor\admin_setting_storagepath(
            'local_moodle_proctor/storagepath',
            get_string('settings_storagepath', 'local_moodle_proctor'),
            get_string('settings_storagepath_desc', 'local_moodle_proctor', (object) [
                'host' => parse_url($CFG->wwwroot, PHP_URL_HOST) ?: 'localhost',
            ]),
            local_moodle_proctor_default_storage_template(),
            PARAM_PATH
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/workerconfigpath',
            get_string('settings_workerconfigpath', 'local_moodle_proctor'),
            get_string('settings_workerconfigpath_desc', 'local_moodle_proctor'),
            \local_moodle_proctor\worker_config_sync::DEFAULT_CONFIG_PATH,
            PARAM_PATH
        ));

        $settings->add(new admin_setting_description(
            'local_moodle_proctor/worker_config_status',
            get_string('settings_worker_config_status', 'local_moodle_proctor'),
            \local_moodle_proctor\worker_config_sync::status_html()
        ));

        $resolvedpath = local_moodle_proctor_resolve_storage_path(
            local_moodle_proctor_get_storage_template()
        );
        $storagecheck = (new \local_moodle_proctor\storage_manager())->check_status();
        $storagemsg = $storagecheck['ok']
            ? get_string('storage_resolved_ok', 'local_moodle_proctor', $resolvedpath)
            : get_string('storage_resolved_fail', 'local_moodle_proctor', (object) [
                'path' => $resolvedpath,
                'error' => $storagecheck['message'],
            ]);
        $settings->add(new admin_setting_description(
            'local_moodle_proctor/storage_status',
            get_string('settings_storage_status', 'local_moodle_proctor'),
            $storagemsg
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/capture_heading',
            get_string('settings_capture', 'local_moodle_proctor'),
            ''
        ));

        $settings->add(new admin_setting_configduration(
            'local_moodle_proctor/camshotinterval',
            get_string('settings_camshotinterval', 'local_moodle_proctor'),
            get_string('settings_camshotinterval_desc', 'local_moodle_proctor'),
            300,
            MINSECS
        ));

        $settings->add(new admin_setting_configduration(
            'local_moodle_proctor/facecheckinterval',
            get_string('settings_facecheckinterval', 'local_moodle_proctor'),
            get_string('settings_facecheckinterval_desc', 'local_moodle_proctor'),
            30,
            1
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/camshotwidth',
            get_string('settings_camshotwidth', 'local_moodle_proctor'),
            '',
            640,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/camshotheight',
            get_string('settings_camshotheight', 'local_moodle_proctor'),
            '',
            480,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/enrollment_heading',
            get_string('settings_enrollment', 'local_moodle_proctor'),
            get_string('settings_enrollment_desc', 'local_moodle_proctor')
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/requireenrollment',
            get_string('settings_requireenrollment', 'local_moodle_proctor'),
            get_string('settings_requireenrollment_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_confightmleditor(
            'local_moodle_proctor/consenttext',
            get_string('settings_consenttext', 'local_moodle_proctor'),
            get_string('settings_consenttext_desc', 'local_moodle_proctor'),
            get_string('settings_consenttext_default', 'local_moodle_proctor'),
            PARAM_RAW
        ));

        $settings->add(new admin_setting_configselect(
            'local_moodle_proctor/enrollmentvalidity',
            get_string('settings_enrollmentvalidity', 'local_moodle_proctor'),
            get_string('settings_enrollmentvalidity_desc', 'local_moodle_proctor'),
            0,
            [
                0 => get_string('settings_enrollmentvalidity_never', 'local_moodle_proctor'),
                30 => get_string('numdays', 'core', 30),
                90 => get_string('numdays', 'core', 90),
                180 => get_string('numdays', 'core', 180),
                365 => get_string('numdays', 'core', 365),
            ]
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/facematch_heading',
            get_string('settings_facematch_heading', 'local_moodle_proctor'),
            get_string('settings_facematch_heading_desc', 'local_moodle_proctor')
        ));

        $settings->add(new admin_setting_configselect(
            'local_moodle_proctor/facematchprovider',
            get_string('settings_facematchprovider', 'local_moodle_proctor'),
            get_string('settings_facematchprovider_desc', 'local_moodle_proctor'),
            'hybrid',
            [
                'local' => get_string('settings_facematchprovider_local', 'local_moodle_proctor'),
                'rekognition' => get_string('settings_facematchprovider_rekognition', 'local_moodle_proctor'),
                'hybrid' => get_string('settings_facematchprovider_hybrid', 'local_moodle_proctor'),
            ]
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/facematchthreshold',
            get_string('settings_facematchthreshold', 'local_moodle_proctor'),
            get_string('settings_facematchthreshold_desc', 'local_moodle_proctor'),
            36,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configselect(
            'local_moodle_proctor/quizreference',
            get_string('settings_quizreference', 'local_moodle_proctor'),
            get_string('settings_quizreference_desc', 'local_moodle_proctor'),
            'face',
            [
                'face' => get_string('settings_quizreference_face', 'local_moodle_proctor'),
                'idcard' => get_string('settings_quizreference_idcard', 'local_moodle_proctor'),
            ]
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/awsaccesskey',
            get_string('settings_awsaccesskey', 'local_moodle_proctor'),
            get_string('settings_awsaccesskey_desc', 'local_moodle_proctor'),
            '',
            PARAM_RAW_TRIMMED
        ));

        $settings->add(new admin_setting_configpasswordunmask(
            'local_moodle_proctor/awssecretkey',
            get_string('settings_awssecretkey', 'local_moodle_proctor'),
            get_string('settings_awssecretkey_desc', 'local_moodle_proctor'),
            ''
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/awsregion',
            get_string('settings_awsregion', 'local_moodle_proctor'),
            get_string('settings_awsregion_desc', 'local_moodle_proctor'),
            'us-east-1',
            PARAM_RAW_TRIMMED
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/rekognitionthreshold',
            get_string('settings_rekognitionthreshold', 'local_moodle_proctor'),
            get_string('settings_rekognitionthreshold_desc', 'local_moodle_proctor'),
            80,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/requirequizidentity',
            get_string('settings_requirequizidentity', 'local_moodle_proctor'),
            get_string('settings_requirequizidentity_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/violation_heading',
            get_string('settings_violation_heading', 'local_moodle_proctor'),
            get_string('settings_violation_heading_desc', 'local_moodle_proctor')
        ));

        $settings->add(new admin_setting_configselect(
            'local_moodle_proctor/violationaction',
            get_string('settings_violationaction', 'local_moodle_proctor'),
            get_string('settings_violationaction_desc', 'local_moodle_proctor'),
            'block',
            [
                'block' => get_string('settings_violationaction_block', 'local_moodle_proctor'),
                'notify' => get_string('settings_violationaction_notify', 'local_moodle_proctor'),
            ]
        ));

        $settings->add(new admin_setting_configselect(
            'local_moodle_proctor/nofacetolerance',
            get_string('settings_nofacetolerance', 'local_moodle_proctor'),
            get_string('settings_nofacetolerance_desc', 'local_moodle_proctor'),
            2,
            [1 => '1', 2 => '2', 3 => '3', 4 => '4', 5 => '5']
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/notifyviolations',
            get_string('settings_notifyviolations', 'local_moodle_proctor'),
            get_string('settings_notifyviolations_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/rekognitionmonthlylimit',
            get_string('settings_rekognitionmonthlylimit', 'local_moodle_proctor'),
            get_string('settings_rekognitionmonthlylimit_desc', 'local_moodle_proctor'),
            1000,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/rekognitionalertpercent',
            get_string('settings_rekognitionalertpercent', 'local_moodle_proctor'),
            get_string('settings_rekognitionalertpercent_desc', 'local_moodle_proctor'),
            90,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/rekognitionalertenabled',
            get_string('settings_rekognitionalertenabled', 'local_moodle_proctor'),
            get_string('settings_rekognitionalertenabled_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/rekognitionkeeplogimages',
            get_string('settings_rekognitionkeeplogimages', 'local_moodle_proctor'),
            get_string('settings_rekognitionkeeplogimages_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/rekognitionexcludetests',
            get_string('settings_rekognitionexcludetests', 'local_moodle_proctor'),
            get_string('settings_rekognitionexcludetests_desc', 'local_moodle_proctor'),
            0
        ));

        $settings->add(new admin_setting_description(
            'local_moodle_proctor/rekognition_status',
            get_string('settings_rekognition_status', 'local_moodle_proctor'),
            \local_moodle_proctor\aws_rekognition::status()['detail']
        ));

        $facereporturl = new moodle_url('/local/moodle_proctor/face_report.php');
        $facesummary = \local_moodle_proctor\face_usage_manager::usage_summary();
        $settings->add(new admin_setting_description(
            'local_moodle_proctor/face_report_link',
            get_string('face_report_title', 'local_moodle_proctor'),
            html_writer::link(
                new moodle_url('/local/moodle_proctor/vision_test.php'),
                get_string('facetest_button', 'local_moodle_proctor'),
                ['class' => 'btn btn-primary me-2 mb-2']
            ) .
            html_writer::link(
                $facereporturl,
                get_string('face_report_open', 'local_moodle_proctor'),
                ['class' => 'btn btn-secondary mb-2']
            ) .
            html_writer::tag('p', get_string('rekognition_usage_detail', 'local_moodle_proctor', (object) [
                'used' => $facesummary->used,
                'limit' => $facesummary->limit,
                'remaining' => $facesummary->remaining ?? '∞',
                'month' => $facesummary->monthlabel,
                'percent' => $facesummary->percent,
            ]), ['class' => 'text-muted small mb-0'])
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/googlevision_heading',
            get_string('settings_googlevision_heading', 'local_moodle_proctor'),
            get_string('settings_googlevision_heading_desc', 'local_moodle_proctor')
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/enablegooglevision',
            get_string('settings_enablegooglevision', 'local_moodle_proctor'),
            get_string('settings_enablegooglevision_desc', 'local_moodle_proctor'),
            0
        ));

        $settings->add(new admin_setting_configpasswordunmask(
            'local_moodle_proctor/googlevisionapikey',
            get_string('settings_googlevisionapikey', 'local_moodle_proctor'),
            get_string('settings_googlevisionapikey_desc', 'local_moodle_proctor'),
            ''
        ));

        $settings->add(new admin_setting_configselect(
            'local_moodle_proctor/googlevisionregion',
            get_string('settings_googlevisionregion', 'local_moodle_proctor'),
            get_string('settings_googlevisionregion_desc', 'local_moodle_proctor'),
            '',
            [
                '' => get_string('googlevision_region_global', 'local_moodle_proctor'),
                'us' => get_string('googlevision_region_us', 'local_moodle_proctor'),
                'eu' => get_string('googlevision_region_eu', 'local_moodle_proctor'),
            ]
        ));

        $settings->add(new admin_setting_description(
            'local_moodle_proctor/googlevision_status',
            get_string('settings_googlevision_status', 'local_moodle_proctor'),
            \local_moodle_proctor\google_vision_ocr::status()['detail']
        ));

        $visionurl = new moodle_url('/local/moodle_proctor/vision_test.php');
        $visiontesthtml = html_writer::link(
            $visionurl,
            get_string('vision_test_button', 'local_moodle_proctor'),
            ['class' => 'btn btn-primary me-2 mb-2']
        );
        $visiontesthtml .= html_writer::tag(
            'p',
            get_string('vision_test_help', 'local_moodle_proctor'),
            ['class' => 'text-muted small mb-0']
        );
        $settings->add(new admin_setting_description(
            'local_moodle_proctor/googlevision_test',
            get_string('vision_test_heading', 'local_moodle_proctor'),
            $visiontesthtml
        ));

        $ocrreporturl = new moodle_url('/local/moodle_proctor/ocr_report.php');
        $summary = \local_moodle_proctor\ocr_usage_manager::usage_summary();
        $settings->add(new admin_setting_description(
            'local_moodle_proctor/ocr_report_link',
            get_string('ocr_report_title', 'local_moodle_proctor'),
            html_writer::link(
                $ocrreporturl,
                get_string('ocr_report_open', 'local_moodle_proctor'),
                ['class' => 'btn btn-secondary mb-2']
            ) .
            html_writer::tag('p', get_string('ocr_report_usage_detail', 'local_moodle_proctor', (object) [
                'used' => $summary->used,
                'limit' => $summary->limit,
                'remaining' => $summary->remaining ?? '∞',
                'month' => $summary->monthlabel,
                'percent' => $summary->percent,
            ]), ['class' => 'text-muted small mb-0'])
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/googlevisionmonthlylimit',
            get_string('settings_googlevisionmonthlylimit', 'local_moodle_proctor'),
            get_string('settings_googlevisionmonthlylimit_desc', 'local_moodle_proctor'),
            1000,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/googlevisionalertpercent',
            get_string('settings_googlevisionalertpercent', 'local_moodle_proctor'),
            get_string('settings_googlevisionalertpercent_desc', 'local_moodle_proctor'),
            90,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/googlevisionalertenabled',
            get_string('settings_googlevisionalertenabled', 'local_moodle_proctor'),
            get_string('settings_googlevisionalertenabled_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/googlevisionkeeplogimages',
            get_string('settings_googlevisionkeeplogimages', 'local_moodle_proctor'),
            get_string('settings_googlevisionkeeplogimages_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/googlevisionexcludetests',
            get_string('settings_googlevisionexcludetests', 'local_moodle_proctor'),
            get_string('settings_googlevisionexcludetests_desc', 'local_moodle_proctor'),
            0
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/googlevisioncountping',
            get_string('settings_googlevisioncountping', 'local_moodle_proctor'),
            get_string('settings_googlevisioncountping_desc', 'local_moodle_proctor'),
            0
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/blockexpiredid',
            get_string('settings_blockexpiredid', 'local_moodle_proctor'),
            get_string('settings_blockexpiredid_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/idocrdebug',
            get_string('settings_idocrdebug', 'local_moodle_proctor'),
            get_string('settings_idocrdebug_desc', 'local_moodle_proctor'),
            0
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/rut_heading',
            get_string('settings_rut_heading', 'local_moodle_proctor'),
            get_string('settings_rut_heading_desc', 'local_moodle_proctor')
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/createrutfield',
            get_string('settings_createrutfield', 'local_moodle_proctor'),
            get_string('settings_createrutfield_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/rutprofileshortname',
            get_string('settings_rutprofileshortname', 'local_moodle_proctor'),
            get_string('settings_rutprofileshortname_desc', 'local_moodle_proctor'),
            'rut',
            PARAM_ALPHANUMEXT
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/requirerutprofile',
            get_string('settings_requirerutprofile', 'local_moodle_proctor'),
            get_string('settings_requirerutprofile_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/comparerutprofile',
            get_string('settings_comparerutprofile', 'local_moodle_proctor'),
            get_string('settings_comparerutprofile_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/syncrutfromid',
            get_string('settings_syncrutfromid', 'local_moodle_proctor'),
            get_string('settings_syncrutfromid_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_description(
            'local_moodle_proctor/rutfield_status',
            get_string('settings_rutfield_status', 'local_moodle_proctor'),
            \local_moodle_proctor\profile_rut_manager::field_status_html()
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/analysis_heading',
            get_string('settings_analysis', 'local_moodle_proctor'),
            get_string('settings_analysis_desc', 'local_moodle_proctor')
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/enablefaceanalysis',
            get_string('settings_enablefaceanalysis', 'local_moodle_proctor'),
            '',
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/pythonenabled',
            get_string('settings_pythonenabled', 'local_moodle_proctor'),
            get_string('settings_pythonenabled_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/embeddedpython',
            get_string('settings_embeddedpython', 'local_moodle_proctor'),
            get_string('settings_embeddedpython_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_description(
            'local_moodle_proctor/python_status',
            get_string('settings_python_status', 'local_moodle_proctor'),
            \local_moodle_proctor\python_runner::status_html()
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/pythontimeout',
            get_string('settings_pythontimeout', 'local_moodle_proctor'),
            get_string('settings_pythontimeout_desc', 'local_moodle_proctor'),
            120,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/livealert_heading',
            get_string('settings_livealert', 'local_moodle_proctor'),
            get_string('settings_livealert_desc', 'local_moodle_proctor')
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/immediateanalysis',
            get_string('settings_immediateanalysis', 'local_moodle_proctor'),
            get_string('settings_immediateanalysis_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/enablelivealerts',
            get_string('settings_enablelivealerts', 'local_moodle_proctor'),
            get_string('settings_enablelivealerts_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/alertadminqueue',
            get_string('settings_alertadminqueue', 'local_moodle_proctor'),
            get_string('settings_alertadminqueue_desc', 'local_moodle_proctor'),
            1
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/alertemail',
            get_string('settings_alertemail', 'local_moodle_proctor'),
            get_string('settings_alertemail_desc', 'local_moodle_proctor'),
            '',
            PARAM_EMAIL
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/queuestaleminutes',
            get_string('settings_queuestaleminutes', 'local_moodle_proctor'),
            get_string('settings_queuestaleminutes_desc', 'local_moodle_proctor'),
            15,
            PARAM_INT
        ));

        $settings->add(new admin_setting_configduration(
            'local_moodle_proctor/queuealertcooldown',
            get_string('settings_queuealertcooldown', 'local_moodle_proctor'),
            get_string('settings_queuealertcooldown_desc', 'local_moodle_proctor'),
            3600,
            PARAM_INT
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/external_worker_heading',
            get_string('settings_external_worker', 'local_moodle_proctor'),
            get_string('settings_external_worker_desc', 'local_moodle_proctor')
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/extension_heading',
            get_string('settings_extension', 'local_moodle_proctor'),
            get_string('settings_extension_desc', 'local_moodle_proctor')
        ));

        $settings->add(new admin_setting_configcheckbox(
            'local_moodle_proctor/enableextension',
            get_string('settings_enableextension', 'local_moodle_proctor'),
            get_string('settings_enableextension_desc', 'local_moodle_proctor'),
            0
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/extensionstoreurl',
            get_string('settings_extensionstoreurl', 'local_moodle_proctor'),
            get_string('settings_extensionstoreurl_desc', 'local_moodle_proctor'),
            '',
            PARAM_URL
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/extensioncrxurl',
            get_string('settings_extensioncrxurl', 'local_moodle_proctor'),
            get_string('settings_extensioncrxurl_desc', 'local_moodle_proctor'),
            '',
            PARAM_URL
        ));

        $settings->add(new admin_setting_description(
            'local_moodle_proctor/extension_install_help',
            get_string('settings_extension_install_help', 'local_moodle_proctor'),
            get_string('settings_extension_install_help_desc', 'local_moodle_proctor')
        ));

        $settings->add(new admin_setting_heading(
            'local_moodle_proctor/retention_heading',
            get_string('settings_retention', 'local_moodle_proctor'),
            ''
        ));

        $settings->add(new admin_setting_configtext(
            'local_moodle_proctor/retentiondays',
            get_string('settings_retentiondays', 'local_moodle_proctor'),
            get_string('settings_retentiondays_desc', 'local_moodle_proctor'),
            90,
            PARAM_INT
        ));

    $ADMIN->add('localplugins', $settings);
}
