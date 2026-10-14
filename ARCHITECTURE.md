# Moodle Proctor — Arquitectura e interconexión

Documento técnico de la suite **Moodle Proctor v1.6.4** (rama `MOODLE_53`, Moodle 5.3 / PHP 8.3+).

Autor: [John Rivera](https://github.com/Johnrivera7) · [johnriveragonzalez7@gmail.com](mailto:johnriveragonzalez7@gmail.com)

---

## 1. Visión general

Suite de **proctoring remoto open source (GPL-3.0+)** para Moodle. Cuatro componentes principales:

| Repo | Componente Moodle | Rol |
|------|-------------------|-----|
| [`moodle_proctor`](https://github.com/Johnrivera7/moodle_proctor) | `local_moodle_proctor` | **Núcleo**: BD, almacenamiento, webservices, informes, verificación de identidad |
| [`moodle_quizaccess_proctor`](https://github.com/Johnrivera7/moodle_quizaccess_proctor) | `quizaccess_moodle_proctor` | **Regla de acceso quiz**: activa proctoring por cuestionario, webcam, capturas |
| [`moodle_block_proctor`](https://github.com/Johnrivera7/moodle_block_proctor) | `block_moodle_proctor` | **Bloque de curso**: estado + enlace a verificación de identidad |
| [`moodle_proctor_python`](https://github.com/Johnrivera7/moodle_proctor_python) | *(no es plugin Moodle)* | **Worker OpenCV**: analiza rostros en capturas vía cola JSON en disco |

**Principio arquitectónico:** casi toda la integración es **por funciones PHP del núcleo** (`lib.php`) y **archivos en disco compartido**. No hay API HTTP entre Moodle y Python.

**Orden de instalación:** `local` → `quizaccess` → `block` → (opcional) Python.

---

## 2. Diagrama de componentes

```mermaid
flowchart TB
    subgraph browser [Navegador estudiante]
        IDJS[identity_verification.js + id_ocr.js]
        QUIZJS[proctor.js quizaccess]
    end

    subgraph moodle [Moodle PHP]
        LOCAL[local_moodle_proctor]
        BLOCK[block_moodle_proctor]
        QUIZ[quizaccess_moodle_proctor]
        CRON[Cron: process_analysis_results]
    end

    subgraph disk [Disco compartido /mnt/storage/sitio]
        ENR[enrollments/]
        SES[sessions/]
        Q[analysis_queue/]
        R[analysis_results/]
    end

    subgraph worker [Servidor - opcional]
        PY[face_counter.py OpenCV]
        WJSON[/var/lib/moodle_proctor/worker.json]
    end

    subgraph gcp [Google Cloud + AWS]
        VISION[Cloud Vision API]
        REKOG[Rekognition CompareFaces]
    end

    BLOCK -->|llama enrollment_manager| LOCAL
    QUIZ -->|prevent_access + setup_attempt_page| LOCAL
    IDJS -->|AJAX parse_id_card + compare_faces + submit_identity| LOCAL
    QUIZJS -->|AJAX upload_snapshot, verify_quiz_identity, log_incident| LOCAL
    LOCAL -->|OCR cédula HTTPS| VISION
    LOCAL -->|Match facial HTTPS| REKOG
    LOCAL --> ENR
    LOCAL --> SES
    LOCAL --> Q
    LOCAL --> WJSON
    Q --> PY
    PY --> R
    CRON --> R
    CRON --> LOCAL
```

### Despliegue típico

```mermaid
flowchart TB
    subgraph single [Un servidor — recomendado]
        M1[Moodle + PHP]
        P1[Worker Python]
        D1["/mnt/storage/campus.ejemplo.cl"]
        M1 --> D1
        P1 --> D1
    end

    subgraph multi [Varios nodos web]
        M2[Nodo web 1]
        M3[Nodo web 2]
        D2["Disco compartido montado en todos los nodos"]
        P2[Worker Python en cualquier nodo]
        M2 --> D2
        M3 --> D2
        P2 --> D2
    end
```

---

## 3. Dependencias entre plugins

```
local_moodle_proctor          ← núcleo, sin dependencias de la suite
        ↑
        ├── block_moodle_proctor      (version.php exige local >= 2026062520)
        └── quizaccess_moodle_proctor (version.php exige local >= 2026062520)

moodle_proctor_python           ← independiente; solo necesita la misma ruta de disco
```

### API pública del núcleo (lo que usan block y quizaccess)

Funciones en `lib.php`:

| Función | Uso |
|---------|-----|
| `local_moodle_proctor_get_config()` | Config global (storage, intervalos, RUT, Python, etc.) |
| `local_moodle_proctor_is_configured()` | ¿Storage escribible? |
| `local_moodle_proctor_storage()` | Instancia de `storage_manager` |
| `local_moodle_proctor_enrollment()` | Instancia de `enrollment_manager` |
| `local_moodle_proctor_session()` | Instancia de `session_manager` |
| `local_moodle_proctor_resolve_storage_path()` | Resuelve placeholders `{moodlehost}` / `{wwwroot}` |

**Block y quizaccess no tienen BD propia de proctoring** (salvo quizaccess que guarda settings por quiz). Todo el estado vive en el núcleo.

---

## 4. Plugin núcleo — `local_moodle_proctor`

**Ruta Moodle:** `local/moodle_proctor/`  
**Versión:** `2026101400` · release `1.6.4-moodle53`

### 4.1 Responsabilidades

- Configuración admin (storage, RUT, umbrales, **Google Cloud Vision**, **Amazon Rekognition**, validación cédula vencida, **verificación identidad al entrar al quiz**, límites y alertas Rekognition, Python, consentimiento)
- Verificación de identidad (cédula chilena + **OCR en servidor vía Google Cloud Vision (PHP)**, fallback Python/Tesseract.js + **match facial local o Rekognition** + liveness + QR dorso)
- **Verificación facial al ingresar y durante el cuestionario** (OpenCV local o Rekognition: cédula enrollment vs. rostro en vivo; registro en `local_moodle_proctor_facematch` + incidencias)
- Sesiones de proctoring durante intentos de quiz
- Capturas webcam, incidencias, informes
- Cola de análisis facial para Python
- Export de ruta a `worker.json` para el worker
- Tareas programadas (importar resultados Python, limpieza)
- Webservices AJAX para el frontend

### 4.2 Modelo de datos (MySQL)

| Tabla | Propósito |
|-------|-----------|
| `local_moodle_proctor_enroll` | Enrollment por usuario+curso: consentimiento, fotos, RUT OCR, face match |
| `local_moodle_proctor_session` | Una sesión por intento de quiz (`attemptid`) |
| `local_moodle_proctor_snapshot` | Cada captura webcam (`sequence`, `facecount`, `alert`) |
| `local_moodle_proctor_incident` | Eventos: tab_hidden, focus_lost, copy, multiple_faces, **identity_mismatch**, **identity_noface**, etc. |
| `local_moodle_proctor_analysis` | Metadata de jobs Python (`status`: pending/done) |
| `local_moodle_proctor_ocr_log` | Log llamadas Google Vision OCR (uso mensual, imágenes) |
| `local_moodle_proctor_facematch` | Log comparaciones faciales Rekognition: enrollment, prueba admin, ingreso quiz (similitud, fotos, matched) |

**Clave:** los archivos en disco se enlazan por **IDs numéricos de Moodle**, no por hashes.

### 4.3 Almacenamiento en disco

Ruta configurable, default `/mnt/storage/{moodlehost}` → ej. `/mnt/storage/campus.ejemplo.cl/`

> **Cloud / proveedor:** da igual AWS, Azure, GCP, on‑premise, etc. Solo hace falta una **ruta montada y escribible** por PHP y (opcionalmente) Python.

```
/mnt/storage/campus.ejemplo.cl/
├── enrollments/{userid}/course_{courseid}/
│   ├── id_card.jpg       ← cédula (verificación identidad)
│   └── reference.jpg     ← rostro de referencia
├── sessions/{courseid}/{quizid}/{attemptid}/
│   └── snap_0001.jpg     ← capturas durante quiz
├── analysis_queue/
│   └── job_{snapshotid}.json
└── analysis_results/
    └── result_{snapshotid}.json
```

Convenciones en `classes/storage_manager.php`:

| Método | Ruta relativa |
|--------|---------------|
| `enrollment_photo_path()` | `enrollments/{userid}/course_{courseid}/reference.jpg` |
| `enrollment_id_photo_path()` | `enrollments/{userid}/course_{courseid}/id_card.jpg` |
| `snapshot_path()` | `sessions/{courseid}/{quizid}/{attemptid}/snap_{NNNN}.jpg` |
| `queue_analysis_job()` | `analysis_queue/job_{snapshotid}.json` |

Ejemplo de job JSON:

```json
{
  "snapshotid": 42,
  "image": "/mnt/storage/campus.ejemplo.cl/sessions/3/7/12/snap_0003.jpg",
  "result": "/mnt/storage/campus.ejemplo.cl/analysis_results/result_42.json",
  "created": 1719234567
}
```

### 4.4 Webservices (AJAX)

Definidos en `db/services.php`:

| Método | Quién lo llama | Qué hace |
|--------|----------------|----------|
| `local_moodle_proctor_parse_id_card` | `amd/src/identity_verification.js` | OCR cédula: Vision → Python → devuelve RUT/nombre/fechas/expired |
| `local_moodle_proctor_compare_faces` | `amd/src/identity_verification.js` | Match facial cédula vs. selfie vía Rekognition CompareFaces (enrollment) |
| `local_moodle_proctor_test_compare_faces` | `amd/src/face_test.js` / `vision_test.php` | Admin: prueba 2 fotos (cédula + rostro) |
| `local_moodle_proctor_verify_quiz_identity` | `quizaccess/amd/src/proctor.js` | Al entrar al quiz: cédula enrollment vs. rostro vivo |
| `local_moodle_proctor_submit_identity` | `amd/src/identity_verification.js` | Guarda cédula + rostro, RUT, matchscore, valida perfil |
| `local_moodle_proctor_test_vision_ocr` | `vision_test.php` / admin | Prueba OCR Vision + estado APIs |
| `local_moodle_proctor_upload_snapshot` | `quizaccess/amd/src/proctor.js` | Sube JPEG base64, crea sesión/snapshot, encola Python |
| `local_moodle_proctor_log_incident` | `proctor.js` | Registra incidencias JS |
| `local_moodle_proctor_heartbeat` | (disponible) | Mantiene sesión viva |
| `local_moodle_proctor_extension_ping` | extensión Chrome (opcional) | Ping extensión |

### 4.5 Páginas principales

| URL | Función |
|-----|---------|
| `/local/moodle_proctor/enrollment.php?courseid=X` | Flujo verificación identidad |
| `/local/moodle_proctor/vision_test.php` | Prueba admin: OCR Vision + ping Rekognition + **prueba 2 fotos** |
| `/local/moodle_proctor/ocr_report.php` | Informe uso mensual OCR Vision |
| `/local/moodle_proctor/face_report.php` | Informe comparaciones faciales Rekognition |
| `/local/moodle_proctor/face_log.php?id=X` | Detalle comparación (fotos referencia + vivo) |
| `/local/moodle_proctor/identity_report.php?courseid=X` | Informe docente: verificaciones quiz + enrollment |
| `/local/moodle_proctor/reports.php` | Informes docente/admin (sesiones) |
| `/local/moodle_proctor/session.php?id=X` | Detalle sesión |
| `/admin/settings.php?section=local_moodle_proctor_settings` | Configuración |

### 4.6 Clases principales

| Clase | Archivo | Rol |
|-------|---------|-----|
| `storage_manager` | `classes/storage_manager.php` | Lectura/escritura disco, cola JSON |
| `enrollment_manager` | `classes/enrollment_manager.php` | Enrollment e identidad |
| `session_manager` | `classes/session_manager.php` | Sesiones y snapshots |
| `incident_logger` | `classes/incident_logger.php` | Registro incidencias |
| `worker_config_sync` | `classes/worker_config_sync.php` | Escribe `worker.json` |
| `profile_rut_manager` | `classes/profile_rut_manager.php` | Campo RUT perfil Moodle |
| `rut_helper` | `classes/rut_helper.php` | Validación/formateo RUT chileno |
| `google_vision_ocr` | `classes/google_vision_ocr.php` | OCR cédula vía Cloud Vision API |
| `id_card_parser` | `classes/id_card_parser.php` | Parseo texto OCR → campos + vigencia |
| `id_ocr_runner` | `classes/id_ocr_runner.php` | Orquesta Vision/Python OCR |
| `ocr_usage_manager` | `classes/ocr_usage_manager.php` | Límites y log uso Vision |
| `face_usage_manager` | `classes/face_usage_manager.php` | Límites, log, alertas email Rekognition |
| `aws_rekognition` | `classes/aws_rekognition.php` | CompareFaces SigV4 (sin SDK) |

### 4.7 Eventos y cron

- **Observer** (`classes/observer.php`): evento `attempt_submitted` → cierra sesión (`session_manager::finish_by_attempt`)
- **Cron cada 5 min** (`task/process_analysis_results`): lee `analysis_results/*.json`, actualiza snapshots, crea incidencia `multiple_faces`
- **Cron diario 03:30** (`task/cleanup_old_files`): borra archivos antiguos según retención

### 4.8 Sync con Python

`worker_config_sync.php` escribe al guardar ajustes en admin:

`/var/lib/moodle_proctor/worker.json`:

```json
{
  "storage": "/mnt/storage/campus.ejemplo.cl",
  "storage_template": "/mnt/storage/{moodlehost}",
  "wwwroot": "https://campus.ejemplo.cl",
  "updated": 1719234567
}
```

---

## 5. Bloque — `block_moodle_proctor`

**Ruta Moodle:** `blocks/moodle_proctor/`  
**Versión:** `2026101400` · release `1.6.4-moodle53`  
**Depende de:** `local_moodle_proctor >= 2026101400`

### Rol

UI ligera en el curso. **No tiene lógica de negocio propia.**

### Cómo se conecta

En `block_moodle_proctor.php`:

1. Llama `local_moodle_proctor_is_configured()` → semáforo storage
2. Instancia `\local_moodle_proctor\enrollment_manager`
3. Llama `$enrollment->is_complete($USER->id, $COURSE->id)`
4. Renderiza template `templates/status.mustache` con:
   - URL a `/local/moodle_proctor/enrollment.php?courseid=...`
   - Estado enrollment pendiente/completo
   - (Opcional) enlace extensión si `enableextension=1`
   - (Docentes con `viewreports`) enlaces a informes de supervisión e **informe de identidad facial** (`identity_report.php`)

### BD propia

Ninguna tabla de proctoring. Solo capabilities en `db/access.php` (`block/moodle_proctor:view`).

---

## 6. Regla quiz — `quizaccess_moodle_proctor`

**Ruta Moodle:** `mod/quiz/accessrule/moodle_proctor/`  
**Versión:** `2026101400` · release `1.6.4-moodle53`  
**Depende de:** `local_moodle_proctor >= 2026101400`

### Rol

Integración con el **motor de reglas de acceso de Moodle Quiz** (`access_rule_base` en `rule.php`).

### BD propia

Tabla `quizaccess_moodle_proctor` (1 fila por quiz):

| Campo | Descripción |
|-------|-------------|
| `proctoringrequired` | Activa supervisión (0/1) |
| `requirewebcam` | Exige cámara (default 1) |
| `requireextension` | Exige extensión Chromium (default 0) |

### Cómo se conecta al núcleo

| Hook de la regla | Integración |
|------------------|-------------|
| `make()` | Solo activa si `proctoringrequired=1` **y** `local_moodle_proctor_is_configured()` |
| `prevent_access()` | Si `requireenrollment`, exige `enrollment_manager->is_complete()` |
| `add_preflight_check_form_fields()` | Muestra texto consentimiento del núcleo |
| `setup_attempt_page()` | Carga AMD `quizaccess_moodle_proctor/proctor` con intervalo del núcleo + config verificación identidad (`requirequizidentity`, `blockquizidentity`) |

### Flujo durante el quiz

```mermaid
sequenceDiagram
    participant S as Estudiante
    participant Q as quizaccess rule
    participant JS as proctor.js
    participant WS as webservices núcleo
    participant SM as session_manager
    participant ST as storage_manager

    S->>Q: Inicia intento (preflight consent)
    Q->>JS: init(attemptid, cmid, ..., identityConfig)
    JS->>JS: getUserMedia webcam
    JS->>WS: verify_quiz_identity (primera captura)
    Note over WS: CompareFaces cédula vs rostro<br/>+ log facematch + incidencia si falla
    WS-->>JS: matched, similarity, message
    alt no coincide + blockquizidentity
        JS->>S: Overlay bloqueo intento
    end
    loop cada N segundos
        JS->>WS: upload_snapshot(base64 JPEG)
        WS->>SM: start session + add_snapshot
        WS->>ST: guarda snap_N.jpg
        WS->>ST: opcional: job_N.json
    end
    JS->>WS: log_incident (tab, copy, paste...)
    Note over S,ST: Al submit quiz → observer cierra sesión
```

### JavaScript (`amd/src/proctor.js`)

- Captura canvas desde `<video>` webcam
- **Al arrancar cámara:** llama `local_moodle_proctor_verify_quiz_identity` (Rekognition: cédula enrollment vs. rostro vivo)
- Muestra overlay de verificación o bloqueo según `blockquizidentity`
- Llama `local_moodle_proctor_upload_snapshot` vía `core/ajax`
- Detecta: `visibilitychange`, `blur`, `copy`, `paste`
- Si `requireextension`: emite evento `moodle-proctor-ping` cada 15s

**Importante:** quizaccess **no escribe en disco directamente**. Todo pasa por webservices del núcleo.

---

## 7. Worker Python — `moodle_proctor_python`

**No es plugin Moodle.** Proceso externo (systemd o cron).

### Rol

Cuenta rostros con OpenCV Haar cascade en capturas del quiz.

### Cómo se conecta

**Solo por filesystem.** No llama a Moodle.

```mermaid
flowchart LR
    subgraph moodle [Moodle PHP]
        ENQ[Encola job JSON]
        CRON[Cron importa resultados]
    end

    subgraph storage [Disco compartido]
        JOB[analysis_queue/job_N.json]
        IMG[sessions/.../snap_N.jpg]
        RES[analysis_results/result_N.json]
    end

    subgraph worker [Worker Python]
        READ[Lee job + imagen]
        CV[OpenCV face count]
        WRITE[Escribe result]
    end

    ENQ --> JOB
    READ --> JOB
    READ --> IMG
    CV --> WRITE
    WRITE --> RES
    CRON --> RES
```

1. Lee jobs de `{storage}/analysis_queue/job_*.json`
2. Abre imagen en ruta absoluta del campo `image`
3. Escribe `{storage}/analysis_results/result_{snapshotid}.json`
4. Borra el job procesado

### Resolución de ruta storage (prioridad)

1. `--storage` CLI
2. Variable de entorno `MOODLE_PROCTOR_STORAGE`
3. `/var/lib/moodle_proctor/worker.json` (escrito por Moodle)

### Salida JSON

```json
{
  "face_count": 2,
  "alert": true,
  "alert_reason": "multiple_faces",
  "snapshotid": 42,
  "processed": 1718467200
}
```

| `face_count` | Significado |
|:------------:|-------------|
| `0` | No detecta rostro — alerta |
| `1` | OK |
| `≥ 2` | Múltiples personas — alerta crítica |

### Cuándo se encola un job

En `session_manager::add_snapshot()` **solo si**:

- `pythonenabled = 1` en config admin
- `enablefaceanalysis = 1`

Si Python no está instalado, el proctoring **sigue funcionando** (capturas + incidencias JS); solo falta detección multi-cara automática.

---

## 8. Flujos end-to-end

### 8.1 Setup admin

```mermaid
flowchart TD
    A[Admin: Storage path + RUT + consentimiento] --> B[Moodle crea carpeta del sitio]
    B --> C[Genera worker.json]
    C --> D[Opcional: systemd moodle-proctor-worker]
```

### 8.2 Verificación de identidad (antes del examen)

```mermaid
flowchart LR
    S1[Docente añade bloque] --> S2[Estudiante → enrollment.php]
    S2 --> S3[Captura cédula auto/manual]
    S3 --> S4[OCR Google Cloud Vision PHP]
    S4 --> S4a[Validar vigencia fechavenc]
    S4a --> S5[Confirmar + liveness]
    S5 --> S5a[Match cédula vs selfie]
    S5a --> S6[QR dorso + revisión]
    S6 --> S7[AJAX submit_identity]
    S7 --> S8[BD enroll + disco + perfil RUT]
    S4 -.->|fallback| S4f[Python Tesseract o Tesseract.js]
    S4f --> S4a
    S5a -.->|rekognition| S5r[AWS CompareFaces]
    S5a -.->|local| S5l[Comparador canvas]
```

```mermaid
sequenceDiagram
    participant JS as identity_verification.js
    participant WS as parse_id_card
    participant R as id_ocr_runner
    participant V as Google Cloud Vision
    participant P as python/id_card_ocr.py
    participant CF as compare_faces
    participant RK as aws_rekognition

    JS->>WS: JPEG base64 cédula
    WS->>R: parse_file()
    alt enablegooglevision + API key
        R->>V: DOCUMENT_TEXT_DETECTION
        V-->>R: fullTextAnnotation
        R->>R: id_card_parser + expired
    else fallback (Vision no configurado)
        R->>P: Tesseract OCR
        P-->>R: JSON campos
    end
    R-->>JS: rut, nombres, fechavenc, expired, engine
    Note over JS: confirmar/corregir → liveness
    alt facematchprovider = rekognition
        JS->>CF: idimage + faceimage
        CF->>RK: compare_faces()
        RK-->>CF: similarity, matched
        CF-->>JS: puntaje
    else local
        JS->>JS: computeMatchScore()
    end
    JS->>WS: submit_identity
```

Detalle:

1. Docente añade `block_moodle_proctor` al curso
2. Estudiante abre `/local/moodle_proctor/enrollment.php?courseid=X` (desde bloque o URL)
3. JS (`identity_verification.js` + `id_card_detect.js`): guías fijas en marco blanco; captura automática (calidad de frame) o botón **Capturar ahora**
4. AJAX `parse_id_card` → `id_ocr_runner::parse_file()`:
   - **Primero:** `google_vision_ocr.php` → Cloud Vision API (`DOCUMENT_TEXT_DETECTION`) → `id_card_parser.php` extrae RUT, apellidos, nombres, fechas y calcula `expired`
   - **Fallback:** `python_runner::run_id_card_ocr()` → `python/id_card_ocr.py` (solo Tesseract) — solo si Vision **no** está configurado; si Vision está activo y falla, no se invoca Python
   - **Último recurso:** Tesseract.js en el navegador si faltan campos
5. Si `blockexpiredid=1` y `expired=true`, se bloquea continuar
6. Estudiante confirma/corrige RUT y nombre → liveness facial → match cédula vs. selfie:
   - **Rekognition:** AJAX `compare_faces` → `aws_rekognition::compare_faces()` (SigV4 REST)
   - **Local:** `computeMatchScore()` en canvas del navegador
7. QR del dorso (RUN/serial SIDIV) → revisión
8. AJAX `submit_identity` → `enrollment_manager.save_identity()`
9. Disco: `id_card.jpg` + `reference.jpg`; BD: `local_moodle_proctor_enroll` (status=complete, RUT, faceverified, facematchscore); Perfil Moodle: campo RUT vía `profile_rut_manager`

Clases PHP OCR/facial: `classes/google_vision_ocr.php`, `classes/id_card_parser.php`, `classes/id_ocr_runner.php`, `classes/aws_rekognition.php`, `classes/ocr_usage_manager.php`.

### 8.3 Intento de quiz supervisado

```mermaid
flowchart TD
    A[Docente activa proctoringrequired] --> B[Estudiante intenta quiz]
    B --> C{¿Enrollment complete?}
    C -->|No| D[Bloqueado por prevent_access]
    C -->|Sí| E[Preflight consent]
    E --> F[proctor.js: webcam + verify_quiz_identity]
    F --> G{¿Rostro coincide con cédula?}
    G -->|No + bloqueo| H[Overlay: intento bloqueado]
    G -->|No sin bloqueo| I[Alerta + incidencia identity_mismatch]
    G -->|Sí| J[Capturas periódicas upload_snapshot]
    I --> J
    J --> K[Observer: sesión finished]
    K --> L[Docente: reports.php + identity_report.php]
```

### 8.4 Análisis facial (opcional)

```mermaid
sequenceDiagram
    participant M as Moodle upload_snapshot
    participant D as Disco compartido
    participant W as worker.py
    participant C as Cron Moodle

    M->>D: snap_0003.jpg + job_42.json
    W->>D: Lee job → analiza imagen OpenCV
    W->>D: result_42.json
    C->>D: Lee result_42.json
    C->>M: Actualiza snapshot + incidencia multiple_faces
```

---

## 9. Matriz de interconexión

| Desde → Hacia | Mecanismo | Datos |
|---------------|-----------|-------|
| block → local | PHP directo (`enrollment_manager`, `is_configured`) | userid, courseid |
| quizaccess → local | PHP directo + webservices vía JS del quiz | attemptid, config |
| local → disco | `storage_manager` | JPG + JSON |
| local → Google Cloud Vision | HTTPS cURL (`google_vision_ocr.php`) | JPEG base64, texto OCR |
| local → Amazon Rekognition | HTTPS SigV4 (`aws_rekognition.php`) | CompareFaces source+target |
| local → Python | Archivos JSON en disco + `worker.json` | snapshotid, rutas (examen) |
| Python → local | Archivos JSON result + cron import | face_count, alert |
| Navegador → local | Webservices AJAX | base64 images, incidents |
| Moodle events → local | Observer quiz submit | attemptid |

**No hay:** REST API propia, colas Redis, mensajería entre servicios, blobs en BD.

---

## 10. Configuración clave (núcleo)

| Setting | Default | Efecto |
|---------|---------|--------|
| `storagepath` | `/mnt/storage/{moodlehost}` | Raíz de evidencias |
| `enablegooglevision` | `1` | OCR cédula vía Cloud Vision API |
| `googlevisionapikey` | *(vacío)* | Clave API `AIza...` |
| `googlevisionregion` | `global` | Endpoint Vision (global/us/eu) |
| `googlevisionmonthlylimit` | `1000` | Límite lecturas OCR/mes |
| `blockexpiredid` | `1` | Bloquea enrollment si cédula vencida |
| `facematchprovider` | `local` | Motor match facial: `local` o `rekognition` |
| `awsaccesskey` / `awssecretkey` | *(vacío)* | Credenciales IAM para Rekognition |
| `awsregion` | `us-east-1` | Región Rekognition |
| `rekognitionthreshold` | `80` | Umbral similitud CompareFaces (%) |
| `requirequizidentity` | `1` | Verificar identidad al entrar al quiz (Rekognition) |
| `blockquizidentity` | `0` | Bloquear intento si no coincide (si no, solo avisa) |
| `rekognitionmonthlylimit` | `1000` | Límite comparaciones faciales/mes |
| `rekognitionalertpercent` | `90` | % para email de alerta Rekognition |
| `rekognitionalertenabled` | `1` | Enviar alertas email Rekognition |
| `rekognitionkeeplogimages` | `1` | Guardar fotos en `{storage}/facematch/` |
| `rekognitionexcludetests` | `0` | Excluir pruebas admin del contador |
| `requireenrollment` | `1` | Block + quizaccess bloquean sin identidad |
| `camshotinterval` | `30` | Frecuencia capturas quiz (segundos) |
| `camshotwidth` / `camshotheight` | `640` / `480` | Resolución capturas |
| `pythonenabled` | `0` | Encola jobs Python |
| `enablefaceanalysis` | `1` | Requiere pythonenabled para encolar |
| `enableextension` | `0` | Extensión Chrome opcional |
| `facematchthreshold` | `55` | Umbral match cédula/rostro (%) |
| `createrutfield` | `1` | Crea campo RUT en perfil si falta |
| `comparerutprofile` | `1` | Compara RUT cédula vs perfil |
| `syncrutfromid` | `1` | Guarda RUT desde cédula en perfil |
| `workerconfigpath` | `/var/lib/moodle_proctor/worker.json` | Sync ruta a Python |
| `retentiondays` | `90` | Días retención archivos |

---

## 11. Capabilities y permisos

**Núcleo** (`db/access.php`):

| Capability | Uso |
|------------|-----|
| `local/moodle_proctor:enroll` | Verificación identidad |
| `local/moodle_proctor:viewreports` | Informes de supervisión |

**Block:**

| Capability | Uso |
|------------|-----|
| `block/moodle_proctor:view` | Ver bloque en curso |

**Quiz (webservices):**

| Capability | Uso |
|------------|-----|
| `mod/quiz:attempt` | Subir capturas e incidencias durante intento |

---

## 12. Qué es obligatorio vs opcional

| Componente | Obligatorio | Notas |
|------------|:-----------:|-------|
| `local_moodle_proctor` | ✅ | Sin esto nada funciona |
| `quizaccess_moodle_proctor` | ✅* | Necesario para supervisar quizzes |
| `block_moodle_proctor` | ⚪ | Recomendado; enrollment accesible por URL directa |
| `moodle_proctor_python` | ⚪ | Solo detección multi-cara automática en examen |
| Google Cloud Vision API | ⚪ | **Recomendado** — OCR cédula en PHP (~1.000/mes gratis) |
| Amazon Rekognition | ⚪ | CompareFaces cédula vs. selfie (~1.000/mes gratis 12 meses) |
| Extensión Chromium | ⚪ | Browser lock reforzado (`moodle_proctor_extension`) |
| Disco compartido | ✅ | Cualquier montaje NFS/NAS/local/cloud |
| HTTPS | ⚠️ | Webcam + OCR en móvil + salida a `vision.googleapis.com` y `rekognition.*.amazonaws.com` |

---

## 13. Versiones actuales (MOODLE_53)

| Plugin | Component | Version | Release |
|--------|-----------|---------|---------|
| moodle_proctor | local_moodle_proctor | 2026101400 | 1.6.4-moodle53 |
| moodle_block_proctor | block_moodle_proctor | 2026101400 | 1.6.4-moodle53 |
| moodle_quizaccess_proctor | quizaccess_moodle_proctor | 2026101400 | 1.6.4-moodle53 |
| moodle_proctor_extension | — | 1.2.0 | Chrome MV3 (opcional) |
| moodle_proctor_python | — | — | legacy externo (opcional) |

---

## 14. Python embebido (v1.5.0+)

Desde **1.5.0** OpenCV vive en `local/moodle_proctor/python/` y se ejecuta vía **cron de Moodle**, sin SSH ni systemd.

```mermaid
sequenceDiagram
    participant CRON as Cron Moodle
    participant PQ as task/process_queue
    participant PR as python_runner.php
    participant PY as face_counter.py
    participant D as analysis_queue/ + analysis_results/

    CRON->>PQ: Cada minuto (si embeddedpython=1)
    PQ->>PR: ensure_venv() si falta python/venv/
    PQ->>D: Escanea job_{snapshotid}.json
    PQ->>PR: run_job(ruta absoluta)
    PR->>PY: proc_open [venv/python, face_counter.py, jobpath]
    PY->>D: Escribe result_{snapshotid}.json, borra job
    Note over CRON,D: task/process_analysis_results importa a BD cada 5 min
```

| Archivo | Rol |
|---------|-----|
| `python/face_counter.py` | Procesa un job JSON |
| `python/venv_bootstrap.sh` | Crea venv + pip install (primer arranque) |
| `classes/python_runner.php` | proc_open, timeout, validación rutas |
| `classes/task/process_queue.php` | Scheduled task — cola → Python |
| `classes/task/process_analysis_results.php` | Importa results → BD |

**Requisitos hosting:** `proc_open` habilitado, `python3` en PATH. Ver [python/README.md](python/README.md).

**Worker externo** (`moodle_proctor_python` + systemd): solo si `embeddedpython=0`. No ejecutar ambos sobre la misma cola.

---

## 15. Resumen ejecutivo

> **Moodle Proctor** es una suite modular: un plugin **local** centraliza BD, storage, webservices e identidad; un **quiz access rule** activa webcam, capturas, bloqueo del navegador e identidad al entrar y durante el intento (OpenCV local o Rekognition); un **block** muestra estado y enlaza al enrollment e informes de identidad; **Google Cloud Vision** hace OCR de cédula en PHP (Tesseract es el fallback); **Amazon Rekognition** es opcional para comparar rostro cédula vs. selfie; **Python embebido** procesa la cola y la identidad local. La integración es **PHP function calls + shared filesystem + HTTPS a APIs cloud**, no microservicios HTTP propios.

---

## 16. Referencias

- [README.md](README.md) — instalación y uso
- [TESTING.md](TESTING.md) — checklist de pruebas
- [BRANCHES.md](BRANCHES.md) — ramas MOODLE_45 / MOODLE_50 / MOODLE_52 / MOODLE_53
- [python/README.md](python/README.md) — Python embebido y seguridad
- [moodle_proctor_python README](https://github.com/Johnrivera7/moodle_proctor_python/blob/MOODLE_53/README.md) — worker externo legacy
