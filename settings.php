<?php
defined('MOODLE_INTERNAL') || die();

/**
 * Admin settings.
 *
 * @package    local_moodle_proctor
 * @copyright  2026 John Rivera
 * @license    http://www.gnu.org/copyleft/gpl.html GNU GPL v3 or later
 */

$ADMIN->add('reports', new admin_externalpage(
    'local_moodle_proctor_reports',
    get_string('reportsmenu', 'local_moodle_proctor'),
    new moodle_url('/local/moodle_proctor/reports.php'),
    'local/moodle_proctor:manage'
));

$settings = new admin_settingpage('local_moodle_proctor_settings', get_string('pluginname', 'local_moodle_proctor'));
if ($ADMIN->fulltree) {
    $ADMIN->add('localplugins', $settings);

    $settings->add(new admin_setting_heading(
        'local_moodle_proctor/storage_heading',
        get_string('settings_storage', 'local_moodle_proctor'),
        get_string('settings_storage_desc', 'local_moodle_proctor')
    ));

    $settings->add(new admin_setting_configtext(
        'local_moodle_proctor/storagepath',
        get_string('settings_storagepath', 'local_moodle_proctor'),
        get_string('settings_storagepath_desc', 'local_moodle_proctor'),
        '/mnt/huawei-sfs/proctor',
        PARAM_PATH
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
        30,
        PARAM_INT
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
        0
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
}
