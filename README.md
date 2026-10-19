# <img src="docs/chile.svg" height="22" alt="Bandera de Chile"> Proctor Chile

[![Moodle](https://img.shields.io/badge/Moodle-5.3-orange?style=flat-square&logo=moodle)](https://moodle.org)
[![PHP](https://img.shields.io/badge/PHP-8.5-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![License](https://img.shields.io/badge/License-GPL--3.0-blue?style=flat-square)](LICENSE)
[![Branch](https://img.shields.io/badge/Branch-MOODLE__53-green?style=flat-square)](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_53)
[![Version](https://img.shields.io/badge/Version-1.8.3-informational?style=flat-square)](version.php)

Plugin **libre (GPL-3.0+)** de supervisión remota para Moodle con **verificación de identidad en el navegador** (cédula chilena por ambos lados + prueba de vida con giro de cabeza), **OCR de cédula vía Google Cloud Vision** (frente y dorso, con fallback Tesseract), **reconocimiento facial real** (motor local OpenCV YuNet + SFace incluido, **Amazon Rekognition** o modo **mixto**), **verificación periódica de identidad y detección de otra persona durante el cuestionario**, **infracciones de integridad académica** con evidencia, **bloqueo del intento en el servidor** hasta que el docente conceda otra oportunidad, **notificaciones por mensaje de Moodle y correo**, **reglas configurables por cuestionario**, bloqueo del navegador, informes, almacenamiento en disco compartido y extensión Chromium.

| | |
|---|---|
| **Autor** | [John Rivera](https://github.com/Johnrivera7) |
| **Contacto** | [johnriveragonzalez7@gmail.com](mailto:johnriveragonzalez7@gmail.com) |
| **Componente** | `local_moodle_proctor` |
| **Instalación** | `local/moodle_proctor/` |
| **Repositorio** | https://github.com/Johnrivera7/moodle_proctor |

> **Rama actual:** `MOODLE_53` — Moodle **5.3** / PHP **8.5**  
> Para Moodle **5.2** use [`MOODLE_52`](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_52). Para Moodle **5.0 / 5.1** use [`MOODLE_50`](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_50). Para Moodle 4.5 use [`MOODLE_45`](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_45).

---

## Suite Proctor Chile (rama MOODLE_53 — versión **1.8.3**)

| | Repositorio | Plugin | Versión | Ruta Moodle |
|---|-------------|--------|---------|-------------|
| 🧠 | [**moodle_proctor**](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_53) | `local_moodle_proctor` | **1.8.3** | `local/moodle_proctor/` |
| 📝 | [**moodle_quizaccess_proctor**](https://github.com/Johnrivera7/moodle_quizaccess_proctor/tree/MOODLE_53) | `quizaccess_moodle_proctor` | **1.8.3** | `mod/quiz/accessrule/moodle_proctor/` |
| 🧩 | [**moodle_block_proctor**](https://github.com/Johnrivera7/moodle_block_proctor/tree/MOODLE_53) | `block_moodle_proctor` | **1.8.3** | `blocks/moodle_proctor/` |
| 🐍 | [**moodle_proctor_python**](https://github.com/Johnrivera7/moodle_proctor_python/tree/MOODLE_53) | Worker OpenCV legacy | opcional | Solo si desactiva Python embebido |
| 🌐 | [**moodle_proctor_extension**](https://github.com/Johnrivera7/moodle_proctor_extension/tree/MOODLE_53) | Extensión Chrome MV3 | **1.3.0** | Navegador |

> Instalar **local → quizaccess → block** (obligatorios). Python embebido viene **dentro de moodle_proctor** desde v1.5 — no hace falta clonar moodle_proctor_python salvo modo legacy. La extensión Chromium sigue siendo opcional.

---

## Novedades en 1.8.3

- Nuevos íconos de los tres plugins con la bandera de Chile.
- Texto de ayuda del motor de comparación facial actualizado (el motor local es reconocimiento facial real en el servidor).

## Novedades en 1.8.2

- El texto de consentimiento por defecto ya no se guarda fijo en el idioma del sitio: si el ajuste está vacío se muestra traducido al idioma de cada usuario. La actualización limpia el valor si era el texto por defecto.

## Novedades en 1.8.1

- **Privacidad:** el plugin declara en la API de privacidad de Moodle el envío de imágenes a Google Cloud Vision (OCR de la cédula) y a Amazon Rekognition (comparación facial), cuando están activados.
- Tesseract.js se carga siempre desde la copia incluida en el plugin (sin CDN).
- Plantillas mustache con contexto de ejemplo; pasan el lint de `moodle-plugin-ci`.

## Novedades en 1.8.0

- **Nuevo nombre visible: Proctor Chile** 🇨🇱 (los componentes técnicos `local_moodle_proctor`, `quizaccess_moodle_proctor` y `block_moodle_proctor` no cambian; actualizar es transparente).
- **Listo para el directorio de plugins de Moodle:** `thirdpartylibs.xml`, módulos AMD compilados con grunt (ESLint sin errores), código PHP sin errores ni advertencias de `moodle-cs`.
- Eliminadas librerías sin uso (jsQR, zxing.min.js) y código muerto; zxing-wasm y MediaPipe se cargan con un loader ES module.
- Las páginas cargan `config.php` directamente (se elimina `bootstrap.php`).

## Novedades en 1.7.0

**Verificación de identidad (inscripción)**
- **Cédula por ambos lados:** captura automática del frente (detecta la foto de la cédula con MediaPipe), lectura del **QR del dorso** en tiempo real (ZXing WASM + detector nativo) y OCR del dorso en segundo plano con Google Vision: lugar de nacimiento, **profesión** y **zona MRZ** con dígitos de control, comparada con el frente.
- **Prueba de vida real:** centrar el rostro, girar la cabeza a un lado y al otro y volver de frente (MediaPipe en el navegador; una foto quieta no pasa). Se guardan las **4 fotos** de la prueba de vida y el rostro **recortado** sin fondo.
- **El servidor decide:** la coincidencia cédula ↔ rostro y la prueba de vida se comprueban en el servidor; ya no se confía en el puntaje que envía el navegador.
- Avisos claros si la cédula o el QR son de **otra persona**; nombres antes que apellidos; revisión con **todos los datos** de la cédula.
- **Vigencia configurable** de la verificación (no vence, 30, 90, 180 o 365 días).

**Durante el cuestionario**
- **Motores de comparación seleccionables:** **Local** (OpenCV YuNet + SFace, modelos incluidos en `python/models`, sin costo), **Amazon Rekognition** o **Mixto** (local en cada foto y Rekognition solo para confirmar sospechas).
- **Dos intervalos:** verificación de identidad (por defecto 5 min, puede usar Rekognition) y detección de **más de una persona / ausencia** (por defecto 30 s, motor local gratis). Al cambiar de página no se repite la verificación de identidad.
- **Foto de referencia configurable:** rostro de frente de la prueba de vida (recomendado) o foto de la cédula.
- **Infracciones de integridad académica** con foto de evidencia e historial: **bloqueo del intento en el servidor** (no se puede seguir ni iniciar otro intento) hasta que un docente, gestor o administrador **conceda otra oportunidad**.
- **Notificaciones** al docente y al estudiante por **mensaje de Moodle y correo**.
- **Reglas por cuestionario** (sección propia «Supervisión» en la configuración del cuestionario, regla de acceso 1.7.0).
- Página **Infracciones de integridad** por curso y por cuestionario (pestaña **Supervisión**).

**Otros**
- Incidencias del navegador registradas con su tipo real (pantalla completa, compartir pantalla, monitores, IA, atajos, salida del navegador).
- Extensión 1.3.0: detecta cuando el foco sale del navegador del examen; el bloque del curso muestra si está instalada y ofrece instalarla desde la Chrome Web Store.
- Privacidad: el borrado de datos elimina también fotos, evidencias e inscripciones del disco; incluye a usuarios que solo se inscribieron.
- Consola del navegador limpia: los mensajes de diagnóstico solo aparecen con el modo desarrollador de Moodle.

---

## Cómo funciona ahora (v1.7.0)

El proctoring es **automático en tiempo real**; el docente revisa evidencia solo cuando hay incidencias o apelaciones.

```mermaid
flowchart TD
    subgraph antes [Antes del examen]
        E1[Estudiante: enrollment identidad]
        E2[Captura cédula en marco]
        E2a[OCR Google Cloud Vision PHP]
        E2b[Validar RUT, nombre y vigencia]
        E2c{Cédula vencida?}
        E3[Liveness rostro → selfie referencia]
        E3a{Motor facial}
        E3b[Local: SFace en el servidor]
        E3c[AWS Rekognition CompareFaces]
        E4[QR dorso + perfil RUT Moodle]
    end

    subgraph ingreso [Al entrar al cuestionario]
        Q0[proctor.js captura rostro]
        Q0a[verify_quiz_identity]
        Q0b{¿Coincide con cédula enrollment?}
        Q0c[Registro facematch + incidencia]
        Q0d{Bloquear intento?}
    end

    subgraph durante [Durante el quiz]
        Q1[Webcam captura cada N seg]
        Q2[Análisis facial Python OpenCV]
        Q3[Alerta live al estudiante]
        Q4[Incidencia en BD + imagen]
        Q5[Cron respaldo si falla análisis]
    end

    subgraph admin [Administración]
        A1[Checklist: Vision + Rekognition + storage]
        A2[Sandbox / vision_test: probar APIs y 2 fotos]
        A3[Informe uso OCR + informe comparaciones faciales]
        A4[Alertas email límites Vision y Rekognition]
    end

    E1 --> E2 --> E2a --> E2b --> E2c
    E2c -->|Vigente o solo aviso| E3
    E2c -->|Vencida + bloqueo activo| X1[Bloqueado]
    E3 --> E3a
    E3a -->|Local| E3b
    E3a -->|Rekognition| E3c
    E3b --> E4
    E3c --> E4
    E4 --> Q0
    Q0 --> Q0a --> Q0b
    Q0b -->|Sí| Q1
    Q0b -->|No| Q0c
    Q0c --> Q0d
    Q0d -->|Sí| X2[Intento bloqueado]
    Q0d -->|No| Q1
    Q1 --> Q2 --> Q3
    Q2 --> Q4
    Q2 -.->|timeout| Q5
    A2 -.-> Q3
    E2a -.->|Vision falla| E2f[Python Tesseract o Tesseract.js]
    E2f --> E2b
```

| Evento | ¿Automático? | ¿Qué ve el estudiante? | ¿Qué ve el docente? |
|--------|:------------:|------------------------|---------------------|
| Registro cédula + rostro | Sí (navegador) | Guías en pantalla, captura auto/manual, **OCR Google Vision** (~2 s) | Enrollment + fotos en disco |
| OCR cédula (RUT, nombre, fechas) | Sí (servidor PHP) | Spinner «Leyendo datos…» → confirmar campos | `engine: google-vision` en debug |
| Cédula vencida | Sí (servidor) | Banner rojo + bloqueo si está activo | Fecha vencimiento en enrollment |
| Match cédula ↔ selfie (enrollment) | Sí | Puntaje similitud en revisión | `matchscore` + motor (`local` / `rekognition`) |
| **Identidad durante el quiz** | Sí (SFace local, Rekognition o mixto) | «Verificando…» al entrar; luego cada intervalo configurado (5 min por defecto) | Incidencia `identity_mismatch` + puntaje |
| 2+ rostros / ausencia | Sí (YuNet local, cada 30 s por defecto) | Banner + miniatura con **cajas rojas** | Incidencia `multiple_faces` / `no_face` |
| Cambio de pestaña, IA, copiar, pantalla | Sí (JS + extensión) | Alerta inmediata | Incidencia registrada |
| **Infracción** (según las reglas del cuestionario) | Sí (servidor) | Examen bloqueado hasta que el docente lo libere | Notificación por mensaje y correo + evidencia en **Infracciones de integridad** |
| Conceder otra oportunidad | No (docente, gestor o admin) | Aviso «Puede continuar» | Historial con quién y cuándo liberó |

---

## Qué debe instalar

### Obligatorio (3 plugins Moodle)

| # | Repositorio | Ruta en Moodle |
|---|-------------|----------------|
| 1 | [moodle_proctor](https://github.com/Johnrivera7/moodle_proctor) | `local/moodle_proctor/` |
| 2 | [moodle_quizaccess_proctor](https://github.com/Johnrivera7/moodle_quizaccess_proctor) | `mod/quiz/accessrule/moodle_proctor/` |
| 3 | [moodle_block_proctor](https://github.com/Johnrivera7/moodle_block_proctor) | `blocks/moodle_proctor/` |

### En el servidor (comprobado al abrir ajustes)

| Requisito | Obligatorio | Notas |
|-----------|:-----------:|-------|
| Moodle 5.3 | ✅ | Rama `MOODLE_53` |
| PHP 8.5 + `json`, `fileinfo`, `mbstring`, `curl` | ✅ | Versión de PHP de la rama `MOODLE_53` |
| HTTPS | ⚠️ | Webcam y OCR en móvil |
| Salida HTTPS del servidor | ⚠️ | Hacia `vision.googleapis.com` (OCR) y `rekognition.*.amazonaws.com` (match facial opcional) |
| Google Cloud Vision API key | ⚠️ | **Recomendado** — OCR cédula en PHP (~1.000 imgs/mes gratis) |
| AWS Rekognition (IAM) | ⚪ | **Opcional** — CompareFaces cédula vs. selfie (~1.000 imgs/mes gratis 12 meses) |
| Ruta de almacenamiento escribible | ✅ | ej. `{dataroot}/proctor` |
| Cron Moodle | ⚠️ | Respaldo análisis facial + limpieza + email cola |
| `python3` + `proc_open` | ⚪ | Solo análisis facial en examen (2 rostros, identidad) |
| moodle_proctor_python | ⚪ | Solo si **desactiva** Python embebido |
| Extensión Chromium | ⚪ | Solo si activa browser lock |

### Qué crea el plugin al instalar / actualizar

Al ejecutar **Notificaciones** (upgrade) o al abrir **Ajustes → Proctor Chile**:

1. **Campo RUT en perfil** — si ya existe un campo `rut` (u otro con "rut" en el nombre), **no se duplica** y los ajustes muestran *"El campo ya existe"*. Si no hay ninguno y *Crear campo RUT* está activo, se crea en la categoría *Proctor Chile*.
2. **Carpetas de storage** — `enrollments/`, `sessions/`, `analysis_queue/`, etc.
3. **worker.json** — en `/var/lib/moodle_proctor/worker.json` (modo legacy Python).
4. **venv Python** — solo para **análisis facial del examen** (`{storage}/python_venv/`), no para OCR de cédula si usa Google Vision.
5. **Google Vision** — no crea archivos; solo requiere clave API en ajustes del plugin.

---

## Cómo probar (administrador / gestor)

### 1 · Checklist tras instalar

1. **Administración → Notificaciones** (upgrade sin errores).
2. **Plugins locales → Proctor Chile** — revisar checklist (PHP, storage, **Google Cloud Vision**, Python opcional).
3. Confirmar **Estado campo RUT**: creado o *ya existía*.
4. **Storage path** escribible (dev: `/tmp/moodle_proctor`).

### 2 · Sandbox de alertas (sin crear quiz)

**Informes → Sandbox proctoring (test)**  
o directo: `/local/moodle_proctor/sandbox.php`

- Permite cámara → **Capturar y analizar** (mismo pipeline que un quiz).
- Ponga **dos personas** frente a la cámara → debe aparecer alerta *múltiples rostros* con cajas.
- Botones **Simular pestaña oculta** / **Simular copiar** → banner como el estudiante.

### 3 · Probar verificación de identidad (cédula)

En sandbox, enlace **Probar verificación de identidad**  
o `/local/moodle_proctor/enrollment.php?courseid=ID_CURSO`

**Recomendado en celular con HTTPS:**

1. Consentimiento → Iniciar.
2. **Paso 1 — Cédula:** encuadre en el marco (cámara **trasera**, buena luz) → captura automática o **Capturar ahora**.
3. **OCR Google Vision** (PHP) lee RUT, nombre y fechas en ~2 s; confirme o corrija. Si la cédula está **vencida**, verá aviso (y bloqueo si está activo).
4. **Liveness** — acercarse, alejarse, girar cabeza.
5. **Match facial** — motor local (SFace), Amazon Rekognition o mixto (según ajustes), calculado en el servidor → puntaje de similitud en revisión.
6. **QR dorso** (opcional) → revisión y envío → fotos en `enrollments/` + RUT en perfil si estaba vacío.

Los docentes/gestores tienen capacidad `local/moodle_proctor:enroll` y pueden probar este flujo igual que un estudiante.

### 4 · Prueba completa con quiz

1. Añadir bloque **Proctor Chile** al curso.
2. Estudiante (o usted) completa enrollment del paso 3.
3. Crear cuestionario → regla **Proctor Chile** activada.
4. Intentar quiz con webcam → **verificación de identidad al entrar** (OpenCV local o Rekognition) + pantalla completa + pantalla compartida + alertas live + informes.

Ver checklist detallado: [TESTING.md](TESTING.md).

### 5 · Probar comparación facial (2 fotos — admin)

En `/local/moodle_proctor/vision_test.php`, sección **Comparación facial — Amazon Rekognition**:

1. Configure credenciales AWS en ajustes del plugin.
2. Capture o suba **foto de la cédula** (rostro) en el panel izquierdo.
3. Capture o suba **foto del rostro en vivo** en el panel derecho.
4. Pulse **Comparar rostros** → verá similitud (%), umbral y si coincide.
5. Revise el registro en `/local/moodle_proctor/face_report.php`.

También puede probar conectividad con el botón **Amazon Rekognition** (ping SigV4) en la misma página.

---

## Arquitectura de la suite

La integración entre componentes es **por archivos en disco** (imágenes + JSON). No hay API HTTP entre Moodle y Python: cualquier ruta escribible sirve (disco local, NFS, NAS, montaje en la nube, etc.).

```mermaid
flowchart LR
    subgraph nav [Navegador]
        STU[Estudiante]
    end

    subgraph moodle [Moodle]
        CORE[local_moodle_proctor]
        BLOCK[block_moodle_proctor]
        QUIZ[quizaccess_moodle_proctor]
    end

    subgraph disk [Disco compartido /mnt/storage/sitio]
        ENR[enrollments/]
        SES[sessions/]
        Q[analysis_queue/]
        R[analysis_results/]
    end

    subgraph cloud [Google Cloud + AWS]
        GCV[Cloud Vision API OCR]
        REK[Rekognition CompareFaces]
    end

    subgraph opt [Opcional]
        PY[Worker Python OpenCV]
        EXT[Extensión Chromium]
    end

    STU --> BLOCK
    STU --> QUIZ
    BLOCK --> CORE
    QUIZ --> CORE
    CORE -->|OCR cédula HTTPS| GCV
    CORE -->|Match facial HTTPS| REK
    CORE --> ENR
    CORE --> SES
    CORE --> Q
    Q --> PY
    PY --> R
    R --> CORE
    STU -.-> EXT
    QUIZ -.-> EXT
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

## Cola JSON en disco (integración Moodle ↔ Python)

El worker **no recibe peticiones HTTP**. Moodle escribe trabajos como archivos JSON; Python los procesa y devuelve resultados en la misma carpeta. Funciona igual en **disco local**, **NFS**, **NAS** o cualquier montaje con lectura/escritura para `www-data`.

```mermaid
sequenceDiagram
    participant Q as quizaccess + JS
    participant M as local_moodle_proctor
    participant S as Disco compartido
    participant W as Worker Python
    participant C as Cron Moodle

    Q->>M: Captura webcam durante quiz
    M->>S: Guarda sessions/.../snap_N.jpg
    M->>S: Escribe analysis_queue/job_N.json
    W->>S: Lee job_N.json
    W->>S: Analiza imagen OpenCV
    W->>S: Escribe analysis_results/result_N.json
    C->>S: Lee result_N.json
    C->>M: Actualiza snapshot + incidencia si hay varias caras
```

Estructura de carpetas bajo la ruta resuelta (ej. `/mnt/storage/campus.ejemplo.cl/`):

```
/mnt/storage/campus.ejemplo.cl/
├── enrollments/{userid}/course_{id}/
│   ├── id_card.jpg          ← cédula capturada
│   └── reference.jpg        ← rostro de referencia
├── idocr_debug/{userid}/    ← depuración OCR (opcional)
├── sessions/{course}/{quiz}/{attempt}/
│   └── snap_0001.jpg        ← capturas del quiz
├── analysis_queue/
│   └── job_42.json          ← cola hacia Python (examen)
├── analysis_results/
│   └── result_42.json       ← respuesta del worker
└── facematch/YYYYMM/
    ├── match_{id}_src.jpg   ← foto referencia (cédula) en log Rekognition
    └── match_{id}_tgt.jpg   ← foto en vivo en log Rekognition
```

### OCR de cédula (enrollment)

El OCR **no usa la cola JSON en disco**. Moodle envía la imagen en base64 a **Google Cloud Vision** (PHP/cURL) y parsea el texto con `id_card_parser.php` (incluye validación de **fecha de vencimiento**). Si Vision falla, prueba Python (`id_card_ocr.py`, solo Tesseract) o Tesseract.js en el navegador.

La **comparación facial** (cédula vs. selfie) tampoco usa la cola JSON: se hace en el paso de revisión del enrollment, vía comparador **local en el navegador** o **Amazon Rekognition CompareFaces** (PHP/SigV4).

```mermaid
sequenceDiagram
    participant JS as identity_verification.js
    participant WS as parse_id_card webservice
    participant R as id_ocr_runner
    participant V as Google Cloud Vision
    participant P as Python id_card_ocr.py

    JS->>WS: JPEG base64 de cédula
    WS->>R: parse_file()
    alt Vision activo + clave API
        R->>V: DOCUMENT_TEXT_DETECTION
        V-->>R: texto completo
        R->>R: id_card_parser extrae campos + expired
    else fallback
        R->>P: Tesseract OCR
        P-->>R: JSON campos
    end
    R-->>WS: rut, nombres, fechavenc, expired, engine
    WS-->>JS: confirmar o corregir campos
```

### Comparación facial (enrollment — revisión)

```mermaid
sequenceDiagram
    participant JS as identity_verification.js
    participant CF as compare_faces webservice
    participant RK as aws_rekognition.php
    participant AWS as Amazon Rekognition

    Note over JS: Tras liveness: idImageData + faceImageData
    alt Motor = rekognition + credenciales AWS
        JS->>CF: idimage + faceimage base64
        CF->>RK: compare_faces()
        RK->>AWS: CompareFaces SigV4
        AWS-->>RK: FaceMatches + Similarity
        RK-->>CF: similarity, matched
        CF-->>JS: puntaje 0-100
    else Motor = local
        JS->>JS: computeMatchScore() en canvas
    end
    JS->>JS: Mostrar revisión + matchscore
```

Ejemplo de `analysis_queue/job_42.json`:

```json
{
  "snapshotid": 42,
  "image": "/mnt/storage/campus.ejemplo.cl/sessions/3/7/12/snap_0003.jpg",
  "result": "/mnt/storage/campus.ejemplo.cl/analysis_results/result_42.json",
  "created": 1719234567
}
```

Moodle también exporta la ruta base a `/var/lib/moodle_proctor/worker.json` para que Python no la configure por separado.

### Nombrado de archivos (IDs de Moodle, no hashes)

Las imágenes y los JSON **no usan hashes aleatorios**. Los nombres llevan **IDs numéricos** de la base de datos de Moodle para que PHP, Python e informes apunten al mismo registro:

| Archivo | Convención | ID en BD |
|---------|------------|----------|
| `enrollments/{userid}/course_{courseid}/id_card.jpg` | usuario + curso | enrollment |
| `enrollments/{userid}/course_{courseid}/reference.jpg` | rostro de referencia | enrollment |
| `sessions/{courseid}/{quizid}/{attemptid}/snap_{NNNN}.jpg` | intento + secuencia | session / snapshot |
| `analysis_queue/job_{snapshotid}.json` | id del snapshot | `local_moodle_proctor_snapshot.id` |
| `analysis_results/result_{snapshotid}.json` | mismo snapshot | idem |

El job JSON incluye la **ruta absoluta** a la imagen (`image`) y dónde escribir el resultado (`result`). Python abre esa ruta directamente; el cron de Moodle importa el JSON por `snapshotid`.

> **Cloud / proveedor:** da igual AWS, Azure, GCP, on‑premise, etc. Solo hace falta una **ruta montada y escribible** por PHP y (opcionalmente) Python — NFS, SMB, EFS, Filestore, disco local, lo que use su infraestructura.

---

## Requisitos

| Requisito | Versión | Obligatorio |
|-----------|---------|:-----------:|
| Moodle | **5.3** (`2026100500`) | ✅ |
| PHP | **8.5** | ✅ |
| Extensiones PHP | `json`, `fileinfo`, `curl`, `mbstring` | ✅ |
| Disco compartido / ruta montada | Escritura por usuario web (local, NFS, NAS, etc.) | ✅ |
| HTTPS | Webcam + OCR en móvil | ⚠️ Fuerte |
| Google Cloud Vision API | OCR de cédula en PHP (~1.000 imgs/mes gratis) — **recomendado** | ⚪ Recomendado |
| Amazon Rekognition | CompareFaces cédula vs. selfie (~1.000 imgs/mes gratis 12 meses) | ⚪ Opcional |
| Python 3.9+ + OpenCV 4.8+ | Motor facial local (YuNet + SFace, modelos incluidos en `python/models`) | ⚪ Recomendado |
| Tesseract OCR + `spa` | Fallback OCR cédula (Python) | ⚪ Opcional |
| Extensión Chromium | Browser lock | ⚪ Opcional |

---

## Características (v1.7.0)

- ✅ **Verificación de identidad en navegador** — cédula chilena (recomendado **celular**, cámara trasera) + liveness facial
- ✅ **OCR de cédula en servidor** — **Google Cloud Vision** (PHP, ~2 s) como motor principal; fallback Python (Tesseract) o Tesseract.js en navegador
- ✅ **Validación cédula vencida** — compara `fechavenc` con fecha actual; bloqueo configurable en enrollment y aviso en pruebas
- ✅ **Comparación facial en el servidor** — motor **local** (OpenCV YuNet + SFace, sin costo), **Amazon Rekognition CompareFaces** o **mixto**
- ✅ **Verificación de identidad durante el quiz** — cada intervalo configurable (5 min por defecto) contra el rostro de la prueba de vida o la foto de la cédula; detección de **más de una persona o ausencia** cada 30 s con el motor local
- ✅ **Infracciones de integridad académica** — evidencia, historial, **bloqueo en el servidor**, notificaciones por mensaje y correo, y «conceder otra oportunidad» para docentes, gestores y administradores
- ✅ **Reglas por cuestionario** — para cada tipo de incidente: solo registrar, notificar o bloquear, desde la N.ª vez
- ✅ **Bloqueo del navegador durante el intento** — pantalla completa, compartir el monitor, bloqueo de copiar/pegar y atajos (Ctrl/Cmd+C, V, P, S, U, F12). La extensión Chrome 1.2 cierra pestañas de IA y avisa si hay un segundo monitor
- ✅ **Informe uso OCR Vision** — contador mensual, límites, alertas por correo, log de pruebas y enrollments reales
- ✅ **Informe comparaciones faciales Rekognition** — contador mensual, límites, alertas, log con fotos (enrollment, pruebas admin, ingreso a quiz)
- ✅ **Página prueba Vision + Rekognition** — `/local/moodle_proctor/vision_test.php` (OCR, ping APIs, **prueba 2 fotos**)
- ✅ **Informe identidad por curso (docente)** — `/local/moodle_proctor/identity_report.php` (verificaciones al entrar + enrollment)
- ✅ **Modo debug OCR** — checkbox en ajustes del plugin; guarda `capture.jpg`, `result.json` y `ocr.log` en `{storage}/idocr_debug/` para depurar lecturas (desactivar en producción).
- ✅ **QR y OCR del dorso** — RUN, número de documento y MRZ del código QR SIDIV; profesión, lugar de nacimiento y MRZ impresa leídos con Google Vision en segundo plano
- ✅ **Campo RUT en perfil** — detecta existente (no duplica), crea si falta, compara y sincroniza desde cédula
- ✅ **Alertas en vivo** — banner al estudiante con miniatura y cajas faciales (2 rostros, identidad, pestaña, copiar)
- ✅ **Análisis facial inmediato** — Python embebido al subir captura; cron como respaldo
- ✅ **Email admin** — si la cola de análisis se estanca (cron caído)
- ✅ **Sandbox admin** — probar alertas y cámara sin quiz real
- ✅ **Checklist de instalación** — requisitos PHP, storage, Python en ajustes
- ✅ **Almacenamiento flexible** — disco local, NFS, NAS, etc.
- ✅ **Captura webcam** + incidencias + informes + Privacy API

---

## Instalación rápida

### 1 · Plugin núcleo (este repo)

```bash
cd /path/to/moodle/local
git clone -b MOODLE_53 https://github.com/Johnrivera7/moodle_proctor.git moodle_proctor
```

### 2 · Regla de cuestionario

```bash
cd /path/to/moodle/mod/quiz/accessrule
git clone -b MOODLE_53 https://github.com/Johnrivera7/moodle_quizaccess_proctor.git moodle_proctor
```

### 3 · Bloque de curso

```bash
cd /path/to/moodle/blocks
git clone -b MOODLE_53 https://github.com/Johnrivera7/moodle_block_proctor.git moodle_proctor
```

### 4 · Actualizar Moodle

**Administración del sitio → Notificaciones**

### 5 · Configurar almacenamiento y RUT

**Administración → Plugins locales → Proctor Chile**

| Ajuste | Ejemplo |
|--------|---------|
| **Storage path** | `/mnt/storage/{moodlehost}` |
| **Usar Google Cloud Vision** | Sí |
| **Clave API Google Vision** | `AIza...` (ver sección [Google Cloud Vision](#google-cloud-vision-ocr-de-cédula--recomendado)) |
| **Región Vision** | `global` |
| **Motor comparación facial** | `Local` o `Amazon Rekognition` |
| **AWS Access Key / Secret / Región** | Solo si usa Rekognition (ver [Amazon Rekognition](#amazon-rekognition-comparación-facial)) |
| **Umbral similitud Rekognition** | `80` |
| **Verificar identidad al entrar al cuestionario** | Sí (OpenCV local por defecto; Rekognition si está configurado) |
| **Bloquear intento si identidad no coincide** | No (solo aviso) o Sí |
| **Límite mensual Rekognition** | `1000` |
| **Bloquear cédulas vencidas** | Sí |
| **Límite mensual OCR Vision** | `1000` |
| **Crear campo RUT si no existe** | Sí |
| **Comparar RUT cédula vs perfil** | Sí |
| **Guardar RUT desde cédula** | Sí |
| **Capture interval** | `30` segundos |

```bash
# Ejemplo: Moodle en https://campus.ejemplo.cl → /mnt/storage/campus.ejemplo.cl
sudo mkdir -p /mnt/storage
sudo chown www-data:www-data /mnt/storage
sudo chmod 770 /mnt/storage
```

El plugin **crea la subcarpeta del sitio** automáticamente y genera **`/var/lib/moodle_proctor/worker.json`** para el servicio Python.

---

## ¿Para qué usa la ruta cada componente?

| Componente | Usa la ruta para |
|------------|------------------|
| **Plugin local** | Cédula, rostro, capturas del quiz, cola y resultados de análisis, debug OCR |
| **Google Cloud Vision** | No escribe en disco; OCR vía HTTPS (`vision.googleapis.com`) |
| **Amazon Rekognition** | No escribe en disco; CompareFaces vía HTTPS (`rekognition.{region}.amazonaws.com`) |
| **Python** | Solo lee la cola `analysis_queue/` y escribe `analysis_results/` (examen, opcional) |
| **worker.json** | Moodle pasa la ruta resuelta a Python — **sin configurar dos veces** |

---

## Flujo de uso

```mermaid
flowchart TD
    A[Admin: storage + Google Vision + Rekognition + RUT] --> B[Docente: bloque Proctor Chile en curso]
    B --> C[Estudiante: captura cédula en marco]
    C --> C1[OCR Google Cloud Vision PHP]
    C1 --> C1a{¿Vencida?}
    C1a -->|Sí + bloqueo| STOP[Cédula rechazada]
    C1a -->|No o solo aviso| C2[Liveness + match facial]
    C2 --> C3[QR dorso + confirmar]
    C3 --> D[RUT guardado o comparado con perfil Moodle]
    D --> E[Docente: activa proctoring en cuestionario]
    E --> F[Estudiante: quiz — verificación identidad al entrar]
    F --> F1{¿Coincide rostro vs cédula?}
    F1 -->|No + bloqueo| STOP2[Intento bloqueado]
    F1 -->|Sí o solo aviso| G[Capturas webcam + incidencias]
    G --> H[Docente: informes supervisión + identidad]
    G -.-> I[Opcional: Python detecta múltiples rostros]
    I --> H
    C1 -.->|fallback| C1b[Python Tesseract o Tesseract.js]
    C1b --> C1a
```

### Verificación de identidad (detalle)

```mermaid
flowchart LR
    S1[Paso 1: alinear y capturar cédula] --> S2[OCR Google Vision PHP]
    S2 --> S2a[Validar vigencia fechavenc]
    S2a --> S2b[Confirmar / corregir RUT y nombre]
    S2b --> S3[Paso 2: liveness facial]
    S3 --> S3a[Match cédula vs selfie]
    S3a --> S4[Paso 3: QR dorso -> RUN/serial]
    S4 --> S5[Revisión y envío]
    S5 --> S6[Perfil Moodle + enrollments/ en disco]
    S2 -.->|fallback| S2f[Python Tesseract o Tesseract.js]
    S2f --> S2a
    S3a -.->|Rekognition| S3r[AWS CompareFaces servidor]
    S3a -.->|Local| S3l[Comparador canvas navegador]
```

> El OCR de cédula usa **Google Cloud Vision** en PHP (recomendado) o fallback Python (`id_card_ocr.py`, solo Tesseract). La comparación facial usa **Rekognition CompareFaces** (si está activo) o el comparador **local** en el navegador. El análisis facial del **examen** sigue en Python/OpenCV.

---

## Google Cloud Vision (OCR de cédula — recomendado)

Lectura de la cédula en **PHP puro** vía [Cloud Vision API](https://cloud.google.com/vision/docs/ocr) (`DOCUMENT_TEXT_DETECTION`). No requiere EasyOCR ni venv para el OCR. Tier gratuito: **~1.000 unidades/mes** en detección de texto ([precios](https://cloud.google.com/vision/pricing?hl=es-419)).

### Cómo obtener la clave API

1. **Proyecto en Google Cloud**  
   - Consola: [https://console.cloud.google.com/projectcreate](https://console.cloud.google.com/projectcreate)  
   - Cree un proyecto (ej. `campus-proctor-ocr`).

2. **Facturación**  
   - Asocie una cuenta de facturación al proyecto ([Facturación](https://console.cloud.google.com/billing)).  
   - El tier gratuito aplica con facturación activa; no se cobra mientras no supere ~1.000 lecturas/mes.

3. **Activar Cloud Vision API**  
   - [APIs y servicios → Biblioteca](https://console.cloud.google.com/apis/library)  
   - Busque **Cloud Vision API** → **Habilitar**.  
   - Enlace directo: [vision.googleapis.com](https://console.cloud.google.com/apis/library/vision.googleapis.com)

4. **Crear clave API**  
   - [APIs y servicios → Credenciales](https://console.cloud.google.com/apis/credentials)  
   - **+ Crear credenciales → Clave API**  
   - Copie la clave (formato `AIza...`).

5. **Restringir la clave (recomendado)**  
   - Edite la clave → **Restricciones de API** → solo **Cloud Vision API**.  
   - **Restricciones de aplicación** → direcciones IP del servidor Moodle (salida HTTPS).

6. **Configurar en Moodle**  
   - *Administración → Plugins → Proctor Chile → Verificación de identidad*  
   - Marque **Usar Google Cloud Vision para leer la cédula**  
   - Pegue la **Clave API**  
   - Región: **Global** (o EU/US si aplica)  
   - Guarde → el checklist debe mostrar ✅ Google Cloud Vision.

7. **Consentimiento**  
   - Actualice el texto de consentimiento del enrollment: la foto de la cédula se procesa en **Google Cloud**.

8. **Red del servidor**  
   - El servidor Moodle debe poder hacer HTTPS a `vision.googleapis.com` (o `eu-vision.googleapis.com` / `us-vision.googleapis.com`).

9. **Verificar conectividad (opcional)**  
   ```bash
   curl -sS -o /dev/null -w "%{http_code}\n" https://vision.googleapis.com/
   ```
   Debe responder `404` o similar (no timeout). Si falla, revise firewall o proxy de salida.

### Flujo OCR (diagrama)

```mermaid
flowchart TD
    A[Captura JPEG en navegador] --> B{Vision activo?}
    B -->|Sí| C[google_vision_ocr.php]
    C --> D[id_card_parser.php]
    D --> E{¿Campos OK?}
    B -->|No| F[id_card_ocr.py Python Tesseract]
    E -->|No| F
    F --> G{¿Campos OK?}
    G -->|No| H[Tesseract.js navegador]
    E -->|Sí| I[Confirmar RUT y nombre]
    G -->|Sí| I
    H --> I
```

### Orden de motores OCR

```
1. Google Cloud Vision (si está activo y hay clave)
2. Python id_card_ocr.py (solo Tesseract) — fallback si Vision no está configurado
3. Tesseract.js en el navegador — si faltan campos
```

> Si Google Vision está activo y falla, **no** se invoca Python OCR (evita procesos pesados en el servidor).

### Depuración

Active *Guardar capturas OCR de cédula (depuración)*. Cada intento guarda `capture.jpg`, `result.json` y `ocr.log` (incluye motor usado y texto crudo Vision) en `{storage}/idocr_debug/{userid}/capture_*/`.

---

## Amazon Rekognition (comparación facial)

Compara el rostro de la **cédula** con el **selfie en vivo** del enrollment usando [CompareFaces](https://docs.aws.amazon.com/rekognition/latest/APIReference/API_CompareFaces.html). La llamada se hace desde PHP con firma **AWS Signature V4** (sin SDK), vía webservice `local_moodle_proctor_compare_faces`.

> **Importante:** Google Cloud Vision solo hace **detección** de rostros (ubicación, emociones), **no** reconocimiento ni comparación. Para match 1:1 use Rekognition o el motor local SFace.

### ¿Cuándo usar cada motor?

| Motor | Dónde corre | Precisión | Costo | Cuándo elegirlo |
|-------|-------------|-----------|-------|-----------------|
| **Local** (default) | Navegador (`computeMatchScore`) | Media | Gratis | Pruebas, sin salida a AWS, privacidad máxima |
| **Amazon Rekognition** | Servidor PHP → AWS | Alta | ~1.000 imgs/mes gratis (12 meses) | Producción, validación seria de identidad |

### Free tier AWS

Según [precios de Rekognition](https://aws.amazon.com/rekognition/pricing/):

- **12 meses** desde la creación de la cuenta AWS.
- **1.000 imágenes/mes gratis** en APIs del Grupo 1 (incluye `CompareFaces`).
- En `CompareFaces`, AWS cuenta **solo la imagen fuente** como unidad procesada (aunque se envían dos imágenes).
- Después del free tier, el costo depende del volumen mensual (ver página de precios).

### Cómo configurar AWS (paso a paso)

#### 1. Crear cuenta AWS

- [https://aws.amazon.com/](https://aws.amazon.com/) → Crear cuenta.
- Active facturación (necesaria incluso para free tier).

#### 2. Crear usuario IAM (recomendado — no usar root)

1. Consola AWS → **IAM** → [Usuarios](https://console.aws.amazon.com/iam/home#/users).
2. **Crear usuario** (ej. `moodle-proctor-rekognition`).
3. Tipo de acceso: **Clave de acceso — Programático**.
4. Permisos: adjunte una política con al menos:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Effect": "Allow",
      "Action": [
        "rekognition:CompareFaces",
        "rekognition:DetectFaces"
      ],
      "Resource": "*"
    }
  ]
}
```

> `DetectFaces` es opcional pero útil para el ping de conectividad en `vision_test.php`.

5. Al finalizar, copie:
   - **Access Key ID** (ej. `AKIA...`)
   - **Secret Access Key** (solo se muestra una vez)

#### 3. Elegir región

Rekognition es regional. Elija la más cercana a su servidor Moodle:

| Región | Código | Endpoint |
|--------|--------|----------|
| N. Virginia (EE.UU.) | `us-east-1` | `rekognition.us-east-1.amazonaws.com` |
| Ohio (EE.UU.) | `us-east-2` | `rekognition.us-east-2.amazonaws.com` |
| São Paulo (Brasil) | `sa-east-1` | `rekognition.sa-east-1.amazonaws.com` |

No hace falta «activar» Rekognition por separado: basta con permisos IAM y la primera llamada API.

#### 4. Configurar en Moodle

**Administración → Plugins → Proctor Chile → Comparación facial:**

| Ajuste | Valor |
|--------|-------|
| **Motor de comparación facial** | `Amazon Rekognition` |
| **AWS Access Key ID** | `AKIA...` |
| **AWS Secret Access Key** | *(secreto IAM)* |
| **Región AWS** | `us-east-1` o `sa-east-1` |
| **Umbral similitud Rekognition (%)** | `80` (recomendado) |

Guarde → en `/local/moodle_proctor/vision_test.php` debe aparecer el estado del motor facial, el botón para probar conectividad Rekognition y la sección **Comparación facial (2 fotos)**.

Ajustes adicionales en la misma sección **Comparación facial**:

| Ajuste | Valor recomendado |
|--------|-------------------|
| **Verificar identidad al entrar al cuestionario** | Sí |
| **Bloquear el intento si la identidad no coincide** | No (solo aviso) o Sí según política |
| **Límite mensual Rekognition** | `1000` |
| **Alertar al llegar a % del límite** | `90` |
| **Guardar imágenes en informe facial** | Sí |

#### 5. Red del servidor

El servidor Moodle debe poder hacer HTTPS de salida a:

```
https://rekognition.{region}.amazonaws.com/
```

Ejemplo de prueba desde el servidor:

```bash
curl -sS -o /dev/null -w "%{http_code}\n" https://rekognition.us-east-1.amazonaws.com/
```

Debe responder `404` o `403` (no timeout). Si falla, revise firewall o proxy de salida.

#### 6. Consentimiento y privacidad

Actualice el texto de consentimiento del enrollment: las fotos del rostro pueden procesarse en **Amazon Web Services** (región configurada) cuando Rekognition está activo.

### Flujo CompareFaces — enrollment (diagrama)

```mermaid
sequenceDiagram
    participant JS as identity_verification.js
    participant WS as compare_faces
    participant PHP as aws_rekognition.php
    participant AWS as rekognition.REGION.amazonaws.com
    participant LOG as face_usage_manager

    JS->>WS: idimage + faceimage (base64 JPEG)
    WS->>PHP: decode + compare_faces()
    PHP->>AWS: POST CompareFaces (SigV4)
    Note over PHP,AWS: SourceImage = cédula<br/>TargetImage = selfie<br/>SimilarityThreshold = 0
    AWS-->>PHP: FaceMatches[].Similarity
    PHP-->>WS: similarity, matched (>= umbral)
    WS->>LOG: record (source=enrollment)
    WS-->>JS: puntaje 0-100
    alt Rekognition falla
        JS->>JS: fallback computeMatchScore() local
    end
```

### Flujo de supervisión durante el cuestionario (v1.7.0)

`proctor.js` toma fotos con dos ritmos y las envía a `upload_snapshot`. El servidor (`proctor_monitor`) las analiza en la misma petición y aplica las reglas del cuestionario.

| Foto | Intervalo (ajuste) | Qué revisa | Motor |
|------|--------------------|------------|-------|
| **Identidad** | `camshotinterval` — 5 min por defecto | Rostros + que sea el estudiante inscrito | `facematchprovider`: local (SFace), Rekognition o mixto |
| **Rostros** | `facecheckinterval` — 30 s por defecto | Más de una persona o nadie frente a la cámara | Local (YuNet), nunca Rekognition |

```mermaid
sequenceDiagram
    participant JS as proctor.js
    participant WS as upload_snapshot
    participant MON as proctor_monitor
    participant FM as face_matcher
    participant QR as quiz_rules
    participant VM as violation_manager

    JS->>WS: foto (purpose = identity | faces)
    WS->>VM: ¿intento bloqueado? (si lo está, no se analiza)
    WS->>MON: analizar
    MON->>FM: comparar con la referencia (identity) o contar rostros (faces)
    FM-->>MON: rostros, similitud, motor
    MON->>QR: regla del cuestionario para el hallazgo
    alt la regla notifica o bloquea
        QR->>VM: infracción + evidencia
        VM-->>VM: mensaje y correo a docentes y estudiante
    end
    MON-->>JS: alerta en vivo / blocked
    Note over JS: blocked = capa sin cierre; el servidor también rechaza attempt.php y el autoguardado
```

- **Mixto:** si el motor local dice que es la misma persona, no se llama a Rekognition; solo se confirma con Rekognition cuando el local ve una posible suplantación.
- **Protección de costos:** aunque el navegador lo pida, la verificación de identidad no se hace más seguido que el intervalo configurado (las recargas de página solo cuentan rostros).
- **Infracciones del navegador** (cambio de pestaña, IA, copiar, pantalla) pasan por `log_incident` y las mismas reglas.
- **Desbloqueo:** `violations.php?courseid=X[&quizid=Y]` → «Conceder otra oportunidad» (capacidad `local/moodle_proctor:releaseattempt`: docente, docente sin edición, gestor y administrador).

### Informe de comparaciones faciales

Similar al informe OCR de Vision:

| Ruta | Contenido |
|------|-----------|
| `/local/moodle_proctor/face_report.php` | Listado admin: fecha, usuario, curso, origen, similitud, resultado |
| `/local/moodle_proctor/face_log.php?id=N` | Detalle con foto referencia + foto en vivo |
| `/local/moodle_proctor/identity_report.php?courseid=X` | Vista docente: verificaciones al entrar + enrollment del curso |

Filtros en `face_report.php`: todas, pruebas admin, enrollment, ingreso a cuestionario, solo no coincidencias.

Orígenes registrados en `local_moodle_proctor_facematch`:

| `source` | Cuándo |
|----------|--------|
| `enrollment` | Match facial durante registro de identidad |
| `facetest` | Prueba de 2 fotos en `vision_test.php` |
| `quiz_entry` | Verificación al entrar al cuestionario |

### Clases PHP involucradas

| Clase | Archivo | Rol |
|-------|---------|-----|
| `aws_rekognition` | `classes/aws_rekognition.php` | SigV4 + CompareFaces + verify_access |
| `face_usage_manager` | `classes/face_usage_manager.php` | Límites, log, alertas email Rekognition |
| `compare_faces` | `classes/external/compare_faces.php` | Webservice AJAX enrollment |
| `test_compare_faces` | `classes/external/test_compare_faces.php` | Webservice admin prueba 2 fotos |
| `verify_quiz_identity` | `classes/external/verify_quiz_identity.php` | Webservice verificación al entrar al quiz |

---

## Pantallas

| Pantalla | Ruta |
|----------|------|
| Ajustes + checklist | `/admin/settings.php?section=local_moodle_proctor_settings` |
| **Sandbox (probar alertas)** | `/local/moodle_proctor/sandbox.php` |
| **Probar Google Vision + Rekognition (2 fotos)** | `/local/moodle_proctor/vision_test.php` |
| **Informe uso OCR Vision** | `/local/moodle_proctor/ocr_report.php` |
| **Informe comparaciones faciales Rekognition** | `/local/moodle_proctor/face_report.php` |
| **Informe identidad por curso (docente)** | `/local/moodle_proctor/identity_report.php?courseid=ID` |
| Informes sesiones | `/local/moodle_proctor/reports.php` |
| Enrollments | `/local/moodle_proctor/enrollments.php` |
| Verificación identidad | `/local/moodle_proctor/enrollment.php?courseid=ID` |
| Detalle sesión | `/local/moodle_proctor/session.php?id=ID` |
| Detalle comparación facial | `/local/moodle_proctor/face_log.php?id=ID` |

---

## Worker Python (opcional)

### Modo recomendado: Python embebido (v1.5+)

Desde la versión **1.5.0**, OpenCV viene dentro del plugin en `python/`. Moodle cron ejecuta el análisis **sin SSH ni systemd**:

1. Activar en admin: **Enable face analysis** + **Enable Python analysis queue** + **Use embedded Python worker**
2. El cron crea el venv en el primer arranque (`python/venv/`)
3. Requiere `proc_open` y `python3` en el servidor

Ver [python/README.md](python/README.md) y [ARCHITECTURE.md](ARCHITECTURE.md).

### Modo legacy: worker externo

Si desactiva **embedded Python**, puede usar [moodle_proctor_python](https://github.com/Johnrivera7/moodle_proctor_python/tree/MOODLE_53) con systemd. **No use ambos modos a la vez** sobre la misma cola.

```bash
sudo mkdir -p /var/lib/moodle_proctor
sudo chown www-data:www-data /var/lib/moodle_proctor
# Guardar ajustes en Moodle → worker.json
sudo systemctl start moodle-proctor-worker
```

---

## Ramas

| Rama | Moodle | PHP | Estado |
|------|--------|-----|--------|
| **`MOODLE_53`** | 5.3 | 8.5 | Activa (por defecto) |
| **`MOODLE_52`** | 5.2 | 8.5+ | Activa |
| **`MOODLE_50`** | 5.0 – 5.1 | 8.2+ | Activa |
| `MOODLE_45` | 4.5+ | 8.1+ | Mantenimiento |

Ver [BRANCHES.md](BRANCHES.md) · Guía de pruebas: [TESTING.md](TESTING.md)

---

## Licencia

GNU GPL v3 or later — [LICENSE](LICENSE)

## Soporte

- **Autor:** [John Rivera](https://github.com/Johnrivera7) · [johnriveragonzalez7@gmail.com](mailto:johnriveragonzalez7@gmail.com)
- **Issues:** https://github.com/Johnrivera7/moodle_proctor/issues
