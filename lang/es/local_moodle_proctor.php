<?php
// Cadenas en español.

defined('MOODLE_INTERNAL') || die();

$string['pluginname'] = 'Moodle Proctor';
$string['privacy:metadata'] = 'El plugin Moodle Proctor almacena datos de enrollment, sesiones, capturas e incidencias de supervisión.';

$string['reportsmenu'] = 'Informes de supervisión';
$string['settings_storage'] = 'Almacenamiento (Huawei SFS / disco compartido)';
$string['settings_storage_desc'] = 'Ruta del sistema de archivos compartido para capturas y fotos de enrollment. Todos los nodos web deben montar la misma ruta.';
$string['settings_storagepath'] = 'Ruta de almacenamiento';
$string['settings_storagepath_desc'] = 'Ruta absoluta, ej. /mnt/huawei-sfs/proctor. Debe ser escribible por el usuario del servidor web.';
$string['settings_capture'] = 'Captura de webcam';
$string['settings_camshotinterval'] = 'Intervalo de captura';
$string['settings_camshotinterval_desc'] = 'Segundos entre capturas de webcam durante un intento de cuestionario.';
$string['settings_camshotwidth'] = 'Ancho de imagen (px)';
$string['settings_camshotheight'] = 'Alto de imagen (px)';
$string['settings_enrollment'] = 'Enrollment de proctoring';
$string['settings_enrollment_desc'] = 'Los estudiantes deben completar el enrollment (consentimiento + foto de referencia) antes de un cuestionario supervisado.';
$string['settings_requireenrollment'] = 'Requerir enrollment';
$string['settings_requireenrollment_desc'] = 'Si está activo, el estudiante debe completar el enrollment antes de acceder al cuestionario.';
$string['settings_consenttext'] = 'Texto de consentimiento';
$string['settings_consenttext_desc'] = 'Se muestra durante el enrollment de proctoring.';
$string['settings_consenttext_default'] = '<p>Consiento la supervisión por webcam durante los exámenes en línea con fines de integridad académica. Las imágenes se almacenan de forma segura según la política institucional.</p>';
$string['settings_analysis'] = 'Análisis facial (worker Python)';
$string['settings_analysis_desc'] = 'Requiere el worker moodle_proctor_python en el servidor. Ver documentación del repositorio.';
$string['settings_enablefaceanalysis'] = 'Habilitar análisis facial';
$string['settings_pythonenabled'] = 'Habilitar cola de análisis Python';
$string['settings_pythonenabled_desc'] = 'Si está activo, los trabajos se escriben en analysis_queue/ para el worker Python.';
$string['settings_extension'] = 'Extensión de navegador';
$string['settings_extension_desc'] = 'Requiere moodle_proctor_extension instalada en navegadores Chromium.';
$string['settings_enableextension'] = 'Requerir extensión de navegador durante intentos';
$string['settings_enableextension_desc'] = 'Los estudiantes deben instalar la extensión Chrome Moodle Proctor. Configure la URL de Chrome Web Store abajo para instalación en un clic.';
$string['settings_extensionstoreurl'] = 'URL Chrome Web Store';
$string['settings_extensionstoreurl_desc'] = 'URL de extensión no listada, ej. https://chrome.google.com/webstore/detail/moodle-proctor/EXTENSION_ID — habilita "Instalar desde navegador" en la página del estudiante.';
$string['settings_extensioncrxurl'] = 'URL descarga CRX (opcional)';
$string['settings_extensioncrxurl_desc'] = 'Enlace directo a archivo .crx hospedado para despliegue IT. La mayoría de navegadores requiere política empresarial para CRX silencioso.';
$string['settings_extension_install_help'] = 'Página de instalación estudiante';
$string['settings_extension_install_help_desc'] = 'Compartir con estudiantes: /local/moodle_proctor/extension_install.php — o enlace desde el bloque del curso cuando la extensión es obligatoria.';
$string['settings_retention'] = 'Retención de datos';
$string['settings_retentiondays'] = 'Retención (días)';
$string['settings_retentiondays_desc'] = 'Las capturas y sesiones más antiguas se eliminan por tarea programada.';

$string['storage_notconfigured'] = 'La ruta de almacenamiento no está configurada.';
$string['storage_notdir'] = 'La ruta de almacenamiento no es un directorio.';
$string['storage_notwritable'] = 'La ruta de almacenamiento no es escribible.';
$string['storage_writefailed'] = 'No se pudo escribir en la ruta de almacenamiento.';
$string['storage_ok'] = 'La ruta de almacenamiento es escribible.';
$string['storage_notready'] = 'El almacenamiento de proctoring no está configurado o no es escribible.';
$string['invalidsession'] = 'Sesión de proctoring no válida.';

$string['enrollment_title'] = 'Enrollment de proctoring';
$string['enrollment_heading'] = 'Complete el enrollment de supervisión';
$string['enrollment_consent'] = 'He leído y acepto el consentimiento de supervisión';
$string['enrollment_capture'] = 'Capturar foto de referencia';
$string['enrollment_submit'] = 'Guardar enrollment';
$string['enrollment_success'] = 'Enrollment de proctoring completado correctamente.';
$string['enrollment_pending'] = 'Enrollment pendiente: se requiere consentimiento y foto de referencia.';
$string['enrollment_complete'] = 'Enrollment completo';

$string['reports_heading'] = 'Informes de supervisión';
$string['reports_course'] = 'Curso';
$string['reports_quiz'] = 'Cuestionario';
$string['reports_user'] = 'Usuario';
$string['reports_incidents'] = 'Incidencias';
$string['reports_view'] = 'Ver sesión';
$string['reports_nosessions'] = 'No se encontraron sesiones de supervisión.';
$string['session_heading'] = 'Detalle de sesión de supervisión';
$string['session_snapshots'] = 'Capturas';
$string['session_incidentlist'] = 'Incidencias';
$string['session_no_incidents'] = 'No hay incidencias registradas.';
$string['verify_storage'] = 'Verificar almacenamiento';

$string['extension_install_title'] = 'Instalar extensión de navegador';
$string['extension_install_heading'] = 'Moodle Proctor — extensión Chrome / Edge';
$string['extension_install_intro'] = 'Para exámenes supervisados necesita la extensión Moodle Proctor. Elija el método más fácil:';
$string['extension_install_recommended'] = 'Recomendado — instalar desde Chrome Web Store';
$string['extension_install_store_desc'] = 'Un clic abre la tienda oficial. Pulse "Añadir a Chrome" y confirme.';
$string['extension_install_store_btn'] = 'Añadir a Chrome / Edge';
$string['extension_install_store_step1'] = 'Pulse el botón (abre Chrome Web Store en nueva pestaña).';
$string['extension_install_store_step2'] = 'Pulse "Añadir a Chrome" o "Obtener" en Edge.';
$string['extension_install_store_step3'] = 'Vuelva aquí — la página detectará la extensión si está instalada.';
$string['extension_install_no_store'] = 'Su institución aún no configuró la URL de Chrome Web Store. Pida al administrador o use instalación manual.';
$string['extension_install_manual_title'] = 'Instalación manual (modo desarrollador)';
$string['extension_install_manual_desc'] = 'Si no hay enlace a la tienda, cargue la extensión sin empaquetar:';
$string['extension_install_manual_step1'] = 'Descargue y descomprima el código de la extensión:';
$string['extension_install_manual_step2'] = 'Abra chrome://extensions en el navegador.';
$string['extension_install_manual_step3'] = 'Active "Modo desarrollador" (arriba a la derecha).';
$string['extension_install_manual_step4'] = 'Pulse "Cargar descomprimida" y seleccione la carpeta (debe contener manifest.json).';
$string['extension_install_download_zip'] = 'Descargar ZIP';
$string['extension_install_open_chrome'] = 'Abrir chrome://extensions';
$string['extension_install_chrome_url_hint'] = 'Si el botón no funciona, copie chrome://extensions en la barra de direcciones.';
$string['extension_install_crx_title'] = 'Paquete CRX (IT / avanzado)';
$string['extension_install_crx_desc'] = 'La institución puede proveer un .crx. Chrome normal bloquea CRX arrastrado salvo política empresarial.';
$string['extension_install_download_crx'] = 'Descargar CRX';
$string['extension_install_enterprise_title'] = 'Despliegue institucional (cero clics para estudiantes)';
$string['extension_install_enterprise_desc'] = 'TI puede instalar en todos los equipos — el estudiante no instala manualmente:';
$string['extension_install_enterprise_google'] = 'Consola Admin → Dispositivos → Chrome → Apps → forzar instalación por ID de extensión.';
$string['extension_install_enterprise_edge'] = 'Intune → Añadir extensión Chrome por ID o política Edge.';
$string['extension_install_detected'] = 'Extensión detectada — listo para exámenes supervisados.';
$string['extension_install_back'] = 'Volver al curso';

$string['task_process_analysis'] = 'Procesar resultados de análisis facial Python';
$string['task_cleanup'] = 'Limpiar archivos antiguos de proctoring';

$string['privacy:metadata:enroll'] = 'Registros de enrollment de proctoring';
$string['privacy:metadata:enroll:userid'] = 'Usuario que completó el enrollment';
$string['privacy:metadata:enroll:consentip'] = 'IP al dar consentimiento';
$string['privacy:metadata:enroll:photopath'] = 'Ruta de la foto de referencia';
$string['privacy:metadata:session'] = 'Registros de sesión de proctoring';
$string['privacy:metadata:session:userid'] = 'Usuario de la sesión';
$string['privacy:metadata:session:timestarted'] = 'Inicio de sesión';
$string['privacy:metadata:snapshot'] = 'Capturas de webcam';
$string['privacy:metadata:snapshot:filepath'] = 'Ruta del archivo de captura';
$string['privacy:metadata:incident'] = 'Incidencias de proctoring';
$string['privacy:metadata:incident:type'] = 'Tipo de incidencia';
$string['privacy:metadata:incident:detail'] = 'Detalle de incidencia';
