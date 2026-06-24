# Moodle Proctor

[![Moodle](https://img.shields.io/badge/Moodle-4.5%2B-orange?style=flat-square&logo=moodle)](https://moodle.org)
[![PHP](https://img.shields.io/badge/PHP-8.1%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![License](https://img.shields.io/badge/License-GPL--3.0-blue?style=flat-square)](LICENSE)
[![Branch](https://img.shields.io/badge/Branch-MOODLE__45-green?style=flat-square)](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_45)
[![Version](https://img.shields.io/badge/Version-1.0.0-informational?style=flat-square)](version.php)
[![Status](https://img.shields.io/badge/Status-Manual%20testing-yellow?style=flat-square)](#-checklist-de-pruebas)

Plugin **libre (GPL-3.0+)** de supervisión remota para Moodle con almacenamiento en **disco compartido montado**, worker **Python** opcional y extensión **Chromium** opcional.

| | |
|---|---|
| **Autor** | [John Rivera](https://github.com/Johnrivera7) |
| **Componente** | `local_moodle_proctor` |
| **Instalación** | `local/moodle_proctor/` |
| **Repositorio** | https://github.com/Johnrivera7/moodle_proctor |

> **Rama activa (Moodle 5.2+):** [`MOODLE_52`](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_52)

---

## Suite Moodle Proctor

| | Repositorio | Plugin | Ruta Moodle |
|---|-------------|--------|-------------|
| 🧠 | [**moodle_proctor**](https://github.com/Johnrivera7/moodle_proctor) | `local_moodle_proctor` | `local/moodle_proctor/` |
| 📝 | [**moodle_quizaccess_proctor**](https://github.com/Johnrivera7/moodle_quizaccess_proctor) | `quizaccess_moodle_proctor` | `mod/quiz/accessrule/moodle_proctor/` |
| 🧩 | [**moodle_block_proctor**](https://github.com/Johnrivera7/moodle_block_proctor) | `block_moodle_proctor` | `blocks/moodle_proctor/` |
| 🐍 | [**moodle_proctor_python**](https://github.com/Johnrivera7/moodle_proctor_python) | Worker OpenCV | Mismo servidor o disco compartido |
| 🌐 | [**moodle_proctor_extension**](https://github.com/Johnrivera7/moodle_proctor_extension) | Extensión Chrome MV3 | Navegador estudiante |

> Instalar **en ese orden**. Python y extensión son **opcionales**.

---

## Arquitectura (cola JSON en disco)

**No hay API HTTP** entre Moodle y Python. Todo pasa por una **ruta montada y escribible** — da igual el proveedor (AWS EFS, Azure Files, GCP Filestore, NFS on‑premise, disco local, etc.).

```mermaid
flowchart LR
    subgraph moodle [Moodle PHP]
        CORE[local_moodle_proctor]
        QUIZ[quizaccess_moodle_proctor]
    end

    subgraph disk [Disco compartido]
        ENR[enrollments/]
        SES[sessions/]
        Q[analysis_queue/]
        R[analysis_results/]
    end

    subgraph opt [Opcional]
        PY[Worker Python]
    end

    QUIZ --> CORE
    CORE --> ENR
    CORE --> SES
    CORE --> Q
    Q --> PY
    PY --> R
    R --> CORE
```

### Nombrado de archivos (IDs de Moodle, no hashes)

| Archivo | Convención | Referencia |
|---------|------------|------------|
| `enrollments/{userid}/course_{courseid}/reference.jpg` | usuario + curso | enrollment |
| `sessions/{courseid}/{quizid}/{attemptid}/snap_{NNNN}.jpg` | intento + secuencia | snapshot |
| `analysis_queue/job_{snapshotid}.json` | ID del snapshot | BD Moodle |
| `analysis_results/result_{snapshotid}.json` | mismo ID | BD Moodle |

El JSON del job incluye la **ruta absoluta** a la imagen; Python la abre directamente.

---

## Requisitos

| Requisito | Versión | Obligatorio |
|-----------|---------|:-----------:|
| Moodle | **4.5+** (`2024100700`) | ✅ |
| PHP | **8.1+** | ✅ |
| Extensiones PHP | `json`, `fileinfo`, `curl` | ✅ |
| Disco compartido / ruta montada | Escritura por usuario web | ✅ |
| Python | **3.9+** + OpenCV | ⚪ Opcional |
| Chromium + extensión | MV3 | ⚪ Opcional |
| HTTPS | Recomendado (webcam) | ⚠️ Fuerte |

---

## Características

- ✅ **Enrollment de proctoring** — consentimiento GDPR + foto de referencia
- ✅ **Almacenamiento en disco** — ruta configurable, sin blobs en BD
- ✅ **Captura webcam** durante cuestionarios (intervalo configurable)
- ✅ **Incidencias** — pestaña oculta, foco, cámara, copiar/pegar
- ✅ **Informes** por curso, usuario y sesión
- ✅ **Cola Python** — detección multi-cara (repo separado, opcional)
- ✅ **Extensión Chromium** — browser lock (repo separado, opcional)
- ✅ **Privacy API** + tareas de limpieza

---

## Instalación rápida

### 1 · Plugin núcleo (este repo)

```bash
cd /path/to/moodle/local
git clone -b MOODLE_45 https://github.com/Johnrivera7/moodle_proctor.git moodle_proctor
```

### 2 · Regla de cuestionario

```bash
cd /path/to/moodle/mod/quiz/accessrule
git clone -b MOODLE_45 https://github.com/Johnrivera7/moodle_quizaccess_proctor.git moodle_proctor
```

### 3 · Bloque de curso

```bash
cd /path/to/moodle/blocks
git clone -b MOODLE_45 https://github.com/Johnrivera7/moodle_block_proctor.git moodle_proctor
```

### 4 · Actualizar Moodle

**Administración del sitio → Notificaciones**

### 5 · Configurar almacenamiento

**Administración → Plugins locales → Moodle Proctor**

| Ajuste | Ejemplo |
|--------|---------|
| **Storage path** | `/mnt/proctor` o `/mnt/storage/{moodlehost}` |
| **Capture interval** | `30` segundos |
| **Require enrollment** | Sí |
| **Python analysis** | No (primera prueba) |

```bash
sudo mkdir -p /mnt/proctor
sudo chown www-data:www-data /mnt/proctor
sudo chmod 770 /mnt/proctor
```

La **misma ruta** debe estar montada en todos los nodos web y ser legible/escribible por el worker Python si lo usa.

### 6 · Componentes opcionales

- Worker Python → [moodle_proctor_python](https://github.com/Johnrivera7/moodle_proctor_python)
- Extensión Chrome → [moodle_proctor_extension](https://github.com/Johnrivera7/moodle_proctor_extension)

---

## Uso

```mermaid
flowchart TD
    A[Admin: ruta de almacenamiento] --> B[Docente: bloque en curso]
    B --> C[Estudiante: enrollment consentimiento + foto]
    C --> D[Docente: proctoring en quiz]
    D --> E[Estudiante: quiz webcam + capturas]
    E --> F[Docente: informes]
    E -.-> G[Opcional: Python multi-cara]
    G --> F
```

---

## Estructura en disco

```
/mnt/proctor/
├── enrollments/{userid}/course_{courseid}/reference.jpg
├── sessions/{courseid}/{quizid}/{attemptid}/snap_0001.jpg
├── analysis_queue/job_{snapshotid}.json      ← Python (opcional)
└── analysis_results/result_{snapshotid}.json
```

---

## Pantallas admin

| Pantalla | Ruta |
|----------|------|
| Ajustes | `/admin/settings.php?section=local_moodle_proctor_settings` |
| Informes | `/local/moodle_proctor/reports.php` |
| Enrollment estudiante | `/local/moodle_proctor/enrollment.php?courseid=ID` |
| Detalle sesión | `/local/moodle_proctor/session.php?id=ID` |

---

## Tareas programadas

| Tarea | Frecuencia |
|-------|------------|
| Process Python face analysis results | Cada 5 min |
| Clean up old proctoring files | Diaria 03:30 |

Asegúrate de que el **cron de Moodle** esté activo.

---

## ✅ Checklist de pruebas

Usa [TESTING.md](TESTING.md) para la guía paso a paso.

| # | Prueba | ¿Listo? |
|---|--------|---------|
| 1 | Instalar 3 plugins sin errores | ✅ Probar |
| 2 | Configurar ruta de disco escribible | ✅ Probar |
| 3 | Enrollment: consentimiento + foto | ✅ Probar |
| 4 | Bloque muestra semáforo correcto | ✅ Probar |
| 5 | Quiz con proctoring + preflight | ✅ Probar |
| 6 | Capturas en disco durante intento | ✅ Probar |
| 7 | Informes muestran sesión e incidencias | ✅ Probar |
| 8 | Worker Python multi-cara | ⚪ Opcional |
| 9 | Extensión browser lock | ⚪ Opcional |
| 10 | PHPUnit + Marketplace validator | ❌ Pendiente |

---

## ¿Está listo para producción?

| Ámbito | Estado |
|--------|--------|
| **Prueba manual en Moodle 4.5** | ✅ Sí — puedes probar ya |
| **Producción masiva** | ⚠️ Tras validar en tu entorno |
| **Moodle Marketplace** | ❌ Faltan tests PHPUnit y validator oficial |

---

## Comparación con BS23 Proctoring

| | Moodle Proctor | [quizaccess_proctoring](https://moodle.org/plugins/quizaccess_proctoring) |
|---|----------------|---------------------------------------------------------------------------|
| Almacenamiento | Disco compartido configurable | moodledata + LONGTEXT |
| Enrollment estudiante | ✅ | Solo admin |
| Python local | ✅ Repo separado | ❌ |
| API comercial | ❌ | Brain Station |
| AWS SDK | ❌ | Sí (conflictos) |

---

## Licencia

GNU GPL v3 or later — [LICENSE](LICENSE)

## Soporte

🐛 [Issues](https://github.com/Johnrivera7/moodle_proctor/issues)
