# Moodle Proctor (`local_moodle_proctor`)

Plugin **libre (GPL-3.0+)** de supervisión remota para Moodle **4.5+**. Alternativa open source integrada con almacenamiento en disco compartido (Huawei SFS), worker Python y extensión Chromium.

- **Autor:** [John Rivera](https://github.com/Johnrivera7)
- **Repositorio:** https://github.com/Johnrivera7/moodle_proctor
- **Rama:** `MOODLE_45`
- **Componente:** `local_moodle_proctor`
- **Versión:** 1.0.0 (`2026061500`)

## Suite Moodle Proctor

| Repositorio | Plugin | Instalación |
|-------------|--------|-------------|
| [moodle_proctor](https://github.com/Johnrivera7/moodle_proctor) | `local_moodle_proctor` | `local/moodle_proctor/` |
| [moodle_quizaccess_proctor](https://github.com/Johnrivera7/moodle_quizaccess_proctor) | `quizaccess_moodle_proctor` | `mod/quiz/accessrule/moodle_proctor/` |
| [moodle_block_proctor](https://github.com/Johnrivera7/moodle_block_proctor) | `block_moodle_proctor` | `blocks/moodle_proctor/` |
| [moodle_proctor_python](https://github.com/Johnrivera7/moodle_proctor_python) | Worker Python | Servidor Huawei |
| [moodle_proctor_extension](https://github.com/Johnrivera7/moodle_proctor_extension) | Extensión Chrome | Navegador del estudiante |

## Características

- **Enrollment de proctoring:** consentimiento GDPR + foto de referencia (no confundir con matrícula Moodle)
- **Almacenamiento SFS:** ruta configurable (`/mnt/huawei-sfs/proctor`), sin S3
- **Captura webcam** durante intentos de cuestionario (intervalo configurable)
- **Incidencias:** pestaña oculta, pérdida de foco, cámara, copiar/pegar
- **Informes** por curso, usuario y sesión
- **Cola Python** para detección multi-cara (OpenCV)
- **Extensión Chromium** opcional (browser lock)
- **Privacy API** (GDPR) y tareas programadas de limpieza

## Requisitos

- Moodle **4.5+** (`2024100700`)
- PHP 8.1+
- Disco compartido montado en **todos** los nodos web (Huawei SFS)
- Usuario web (`www-data` / `nginx`) con permisos de escritura en la ruta
- (Opcional) Python 3.9+ + `opencv-python-headless` para análisis facial
- (Opcional) Extensión Chrome para browser lock

## Instalación

### 1. Copiar plugin (primero este)

```bash
cd /path/to/moodle/local
git clone -b MOODLE_45 https://github.com/Johnrivera7/moodle_proctor.git moodle_proctor
```

### 2. Instalar dependencias de la suite

```bash
cd /path/to/moodle/mod/quiz/accessrule
git clone -b MOODLE_45 https://github.com/Johnrivera7/moodle_quizaccess_proctor.git moodle_proctor

cd /path/to/moodle/blocks
git clone -b MOODLE_45 https://github.com/Johnrivera7/moodle_block_proctor.git moodle_proctor
```

### 3. Actualizar Moodle

**Administración del sitio → Notificaciones**

### 4. Configurar almacenamiento

**Administración → Plugins locales → Moodle Proctor**

| Ajuste | Ejemplo |
|--------|---------|
| Storage path | `/mnt/huawei-sfs/proctor` |
| Capture interval | 30 s |
| Require enrollment | Sí |
| Python analysis | Sí (si worker activo) |

Montar SFS en Huawei Cloud y verificar permisos:

```bash
mkdir -p /mnt/huawei-sfs/proctor
chown www-data:www-data /mnt/huawei-sfs/proctor
chmod 770 /mnt/huawei-sfs/proctor
```

### 5. Worker Python (opcional)

Ver [moodle_proctor_python](https://github.com/Johnrivera7/moodle_proctor_python).

### 6. Extensión (opcional)

Ver [moodle_proctor_extension](https://github.com/Johnrivera7/moodle_proctor_extension).

## Uso

1. Admin configura `local_moodle_proctor` (ruta SFS)
2. Docente añade bloque **Moodle Proctor** al curso
3. Estudiante completa **enrollment** (consentimiento + foto)
4. Docente edita cuestionario → **Restricciones extra** → **Enable proctoring**
5. Durante el examen: capturas automáticas + log de incidencias
6. Docente revisa **Informes de supervisión**

## Estructura SFS

```
/mnt/huawei-sfs/proctor/
├── enrollments/{userid}/course_{courseid}/reference.jpg
├── sessions/{courseid}/{quizid}/{attemptid}/snap_0001.jpg
├── analysis_queue/job_{snapshotid}.json
└── analysis_results/result_{snapshotid}.json
```

## Webservices (AJAX)

Habilitar servicio web **Moodle mobile web service** o servicio personalizado con funciones:

- `local_moodle_proctor_upload_snapshot`
- `local_moodle_proctor_log_incident`
- `local_moodle_proctor_heartbeat`
- `local_moodle_proctor_extension_ping`

## Tareas programadas

| Tarea | Frecuencia |
|-------|------------|
| Process Python face analysis results | Cada 5 min |
| Clean up old proctoring files | Diaria 03:30 |

## Privacidad

Este plugin almacena imágenes faciales y metadatos de supervisión. Configure texto de consentimiento y retención (días). Implementa `core_privacy\local\metadata\provider`.

## Comparación con quizaccess_proctoring (BS23)

| Tema | Moodle Proctor | BS23 Proctoring |
|------|----------------|-----------------|
| Licencia | GPL / control total | GPL + API comercial BS |
| Almacenamiento | SFS configurable | moodledata + LONGTEXT |
| Enrollment estudiante | Sí | Solo admin sube fotos |
| Python local | Sí | No |
| Extensión navegador | Sí | No |
| AWS SDK | No | Sí (conflictos) |

## Licencia

GNU GPL v3 or later — ver [LICENSE](LICENSE).

## Soporte

Issues: https://github.com/Johnrivera7/moodle_proctor/issues
