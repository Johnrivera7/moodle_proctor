<?php
// English language strings.

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Moodle Proctor';
$string['privacy:metadata'] = 'The Moodle Proctor plugin stores proctoring enrollment, session, snapshot and incident data.';

$string['reportsmenu'] = 'Proctoring reports';
$string['settings_storage'] = 'Storage (Huawei SFS / shared disk)';
$string['settings_storage_desc'] = 'Configure the shared filesystem path for snapshots and enrollment photos. All web nodes must mount the same path.';
$string['settings_storagepath'] = 'Storage path';
$string['settings_storagepath_desc'] = 'Absolute path, e.g. /mnt/huawei-sfs/proctor. Must be writable by the web server user.';
$string['settings_capture'] = 'Webcam capture';
$string['settings_camshotinterval'] = 'Capture interval';
$string['settings_camshotinterval_desc'] = 'Seconds between webcam snapshots during a quiz attempt.';
$string['settings_camshotwidth'] = 'Image width (px)';
$string['settings_camshotheight'] = 'Image height (px)';
$string['settings_enrollment'] = 'Proctoring enrollment';
$string['settings_enrollment_desc'] = 'Students must complete proctoring enrollment (consent + reference photo) before attempting a proctored quiz.';
$string['settings_requireenrollment'] = 'Require enrollment';
$string['settings_requireenrollment_desc'] = 'When enabled, students must enroll in proctoring before quiz access.';
$string['settings_consenttext'] = 'Consent text';
$string['settings_consenttext_desc'] = 'Displayed during proctoring enrollment.';
$string['settings_consenttext_default'] = '<p>I consent to webcam monitoring during online exams for academic integrity purposes. Images are stored securely and processed according to institutional policy.</p>';
$string['settings_analysis'] = 'Face analysis (Python worker)';
$string['settings_analysis_desc'] = 'Requires moodle_proctor_python worker running on the server. See repository documentation.';
$string['settings_enablefaceanalysis'] = 'Enable face analysis';
$string['settings_pythonenabled'] = 'Enable Python analysis queue';
$string['settings_pythonenabled_desc'] = 'When enabled, snapshot jobs are written to analysis_queue/ for the Python worker.';
$string['settings_extension'] = 'Browser extension';
$string['settings_extension_desc'] = 'Requires moodle_proctor_extension installed in Chromium browsers.';
$string['settings_enableextension'] = 'Require browser extension during attempts';
$string['settings_enableextension_desc'] = 'Students must install the Moodle Proctor Chrome extension. Configure the Chrome Web Store URL below for one-click install.';
$string['settings_extensionstoreurl'] = 'Chrome Web Store URL';
$string['settings_extensionstoreurl_desc'] = 'Unlisted extension URL, e.g. https://chrome.google.com/webstore/detail/moodle-proctor/EXTENSION_ID — enables "Install from browser" on the student page.';
$string['settings_extensioncrxurl'] = 'CRX download URL (optional)';
$string['settings_extensioncrxurl_desc'] = 'Direct link to a hosted .crx file for IT deployment. Most browsers require enterprise policy for silent CRX install.';
$string['settings_extension_install_help'] = 'Student install page';
$string['settings_extension_install_help_desc'] = 'Share with students: /local/moodle_proctor/extension_install.php — or add the link in the course block when extension is required.';
$string['settings_retention'] = 'Data retention';
$string['settings_retentiondays'] = 'Retention (days)';
$string['settings_retentiondays_desc'] = 'Snapshots and sessions older than this are deleted by scheduled task.';

$string['storage_notconfigured'] = 'Storage path is not configured.';
$string['storage_notdir'] = 'Storage path is not a directory.';
$string['storage_notwritable'] = 'Storage path is not writable.';
$string['storage_writefailed'] = 'Could not write to storage path.';
$string['storage_ok'] = 'Storage path is writable.';
$string['storage_notready'] = 'Proctoring storage is not configured or not writable.';
$string['invalidsession'] = 'Invalid proctoring session.';

$string['enrollment_title'] = 'Proctoring enrollment';
$string['enrollment_heading'] = 'Complete proctoring enrollment';
$string['enrollment_consent'] = 'I have read and accept the monitoring consent';
$string['enrollment_capture'] = 'Capture reference photo';
$string['enrollment_submit'] = 'Save enrollment';
$string['enrollment_success'] = 'Proctoring enrollment completed successfully.';
$string['enrollment_pending'] = 'Enrollment pending: consent and reference photo required.';
$string['enrollment_complete'] = 'Enrollment complete';

$string['reports_heading'] = 'Proctoring reports';
$string['reports_course'] = 'Course';
$string['reports_quiz'] = 'Quiz';
$string['reports_user'] = 'User';
$string['reports_incidents'] = 'Incidents';
$string['reports_view'] = 'View session';
$string['reports_nosessions'] = 'No proctoring sessions found.';
$string['session_heading'] = 'Proctoring session detail';
$string['session_snapshots'] = 'Snapshots';
$string['session_incidentlist'] = 'Incidents';
$string['session_no_incidents'] = 'No incidents recorded.';
$string['verify_storage'] = 'Verify storage';

$string['extension_install_title'] = 'Install browser extension';
$string['extension_install_heading'] = 'Moodle Proctor — Chrome / Edge extension';
$string['extension_install_intro'] = 'For proctored exams you need the Moodle Proctor browser extension. Choose the easiest method below.';
$string['extension_install_recommended'] = 'Recommended — install from Chrome Web Store';
$string['extension_install_store_desc'] = 'One click opens the official store page. Click "Add to Chrome" and confirm.';
$string['extension_install_store_btn'] = 'Add to Chrome / Edge';
$string['extension_install_store_step1'] = 'Click the button above (opens Chrome Web Store in a new tab).';
$string['extension_install_store_step2'] = 'Click "Add to Chrome" or "Get" in Edge.';
$string['extension_install_store_step3'] = 'Return here — the page will detect the extension if installed.';
$string['extension_install_no_store'] = 'Your institution has not configured a Chrome Web Store URL yet. Ask your administrator, or use manual install below.';
$string['extension_install_manual_title'] = 'Manual install (developer mode)';
$string['extension_install_manual_desc'] = 'If the Web Store link is not available, load the extension unpacked:';
$string['extension_install_manual_step1'] = 'Download and unzip the extension source:';
$string['extension_install_manual_step2'] = 'Open chrome://extensions in your browser.';
$string['extension_install_manual_step3'] = 'Enable "Developer mode" (top right).';
$string['extension_install_manual_step4'] = 'Click "Load unpacked" and select the unzipped folder (must contain manifest.json).';
$string['extension_install_download_zip'] = 'Download ZIP';
$string['extension_install_open_chrome'] = 'Open chrome://extensions';
$string['extension_install_chrome_url_hint'] = 'If the button does not work, copy chrome://extensions into the address bar.';
$string['extension_install_crx_title'] = 'CRX package (IT / advanced)';
$string['extension_install_crx_desc'] = 'Your institution may provide a pre-built .crx file. Normal Chrome blocks drag-and-drop CRX unless deployed via enterprise policy.';
$string['extension_install_download_crx'] = 'Download CRX';
$string['extension_install_enterprise_title'] = 'Institutional deployment (zero click for students)';
$string['extension_install_enterprise_desc'] = 'IT can push the extension to all devices — students never install manually:';
$string['extension_install_enterprise_google'] = 'Admin console → Devices → Chrome → Apps & extensions → force-install by extension ID.';
$string['extension_install_enterprise_edge'] = 'Intune → Add Chrome extension by ID or deploy Edge add-on policy.';
$string['extension_install_detected'] = 'Extension detected — you are ready for proctored exams.';
$string['extension_install_back'] = 'Back to course';

$string['task_process_analysis'] = 'Process Python face analysis results';
$string['task_cleanup'] = 'Clean up old proctoring files';

$string['privacy:metadata:enroll'] = 'Proctoring enrollment records';
$string['privacy:metadata:enroll:userid'] = 'The user who enrolled';
$string['privacy:metadata:enroll:consentip'] = 'IP address when consent was given';
$string['privacy:metadata:enroll:photopath'] = 'Path to reference photo';
$string['privacy:metadata:session'] = 'Proctoring session records';
$string['privacy:metadata:session:userid'] = 'The user in the session';
$string['privacy:metadata:session:timestarted'] = 'Session start time';
$string['privacy:metadata:snapshot'] = 'Webcam snapshots';
$string['privacy:metadata:snapshot:filepath'] = 'Path to snapshot file';
$string['privacy:metadata:incident'] = 'Proctoring incidents';
$string['privacy:metadata:incident:type'] = 'Incident type';
$string['privacy:metadata:incident:detail'] = 'Incident detail';
