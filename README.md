# Moodle Proctor

[![Moodle](https://img.shields.io/badge/Moodle-5.2%2B-orange?style=flat-square&logo=moodle)](https://moodle.org)
[![PHP](https://img.shields.io/badge/PHP-8.5%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![License](https://img.shields.io/badge/License-GPL--3.0-blue?style=flat-square)](LICENSE)
[![Branch](https://img.shields.io/badge/Branch-MOODLE__52-green?style=flat-square)](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_52)
[![Version](https://img.shields.io/badge/Version-1.5.0-informational?style=flat-square)](version.php)

Plugin **libre (GPL-3.0+)** de supervisión remota para Moodle con **verificación de identidad en el navegador** (cédula chilena + rostro), almacenamiento en disco compartido, worker Python opcional y extensión Chromium opcional.

| | |
|---|---|
| **Autor** | [John Rivera](https://github.com/Johnrivera7) |
| **Contacto** | [johnriveragonzalez7@gmail.com](mailto:johnriveragonzalez7@gmail.com) |
| **Componente** | `local_moodle_proctor` |
| **Instalación** | `local/moodle_proctor/` |
| **Repositorio** | https://github.com/Johnrivera7/moodle_proctor |

> **Rama actual:** `MOODLE_52` — Moodle **5.2+** / PHP **8.5+**  
> Para Moodle 4.5 use la rama [`MOODLE_45`](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_45).

---

## Suite Moodle Proctor (rama MOODLE_52)

| | Repositorio | Plugin | Ruta Moodle |
|---|-------------|--------|-------------|
| 🧠 | [**moodle_proctor**](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_52) | `local_moodle_proctor` | `local/moodle_proctor/` |
| 📝 | [**moodle_quizaccess_proctor**](https://github.com/Johnrivera7/moodle_quizaccess_proctor/tree/MOODLE_52) | `quizaccess_moodle_proctor` | `mod/quiz/accessrule/moodle_proctor/` |
| 🧩 | [**moodle_block_proctor**](https://github.com/Johnrivera7/moodle_block_proctor/tree/MOODLE_52) | `block_moodle_proctor` | `blocks/moodle_proctor/` |
| 🐍 | [**moodle_proctor_python**](https://github.com/Johnrivera7/moodle_proctor_python/tree/MOODLE_52) | Worker OpenCV | Mismo servidor o nodo con disco compartido |
| 🌐 | [**moodle_proctor_extension**](https://github.com/Johnrivera7/moodle_proctor_extension/tree/MOODLE_52) | Extensión Chrome MV3 | Navegador (opcional) |

> Instalar **en ese orden**. Python y extensión son **opcionales** — la verificación de identidad funciona solo con el navegador.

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

    subgraph opt [Opcional]
        PY[Worker Python]
        EXT[Extensión Chromium]
    end

    STU --> BLOCK
    STU --> QUIZ
    BLOCK --> CORE
    QUIZ --> CORE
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
├── sessions/{course}/{quiz}/{attempt}/
│   └── snap_0001.jpg        ← capturas del quiz
├── analysis_queue/
│   └── job_42.json          ← cola hacia Python
└── analysis_results/
    └── result_42.json       ← respuesta del worker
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
| Moodle | **5.2+** (`2026042000`) | ✅ |
| PHP | **8.5+** | ✅ |
| Extensiones PHP | `json`, `fileinfo`, `curl`, `mbstring` | ✅ |
| Disco compartido / ruta montada | Escritura por usuario web (local, NFS, NAS, etc.) | ✅ |
| HTTPS | Webcam + OCR en móvil | ⚠️ Fuerte |
| Python 3.9+ + OpenCV | Worker facial | ⚪ Opcional |
| Extensión Chromium | Browser lock | ⚪ Opcional |

---

## Características (v1.4.1)

- ✅ **Verificación de identidad en navegador** — cédula chilena (cámara trasera) + liveness facial (acercarse/alejarse/girar)
- ✅ **OCR automático** — lectura de RUT y nombre con Tesseract.js
- ✅ **Campo RUT en perfil Moodle** — detecta campo existente, lo crea si falta, compara y sincroniza
- ✅ **Almacenamiento flexible** — `/mnt/storage/{moodlehost}`, auto-creación y verificación de permisos
- ✅ **Sync automático con Python** — escribe `worker.json`; el worker no necesita `--storage` en systemd
- ✅ **Captura webcam** durante cuestionarios (intervalo configurable)
- ✅ **Incidencias** — pestaña oculta, foco, cámara, copiar/pegar
- ✅ **Informes** por curso, usuario y sesión
- ✅ **Cola Python** — detección multi-cara (opcional)
- ✅ **Privacy API** + tareas de limpieza

---

## Instalación rápida

### 1 · Plugin núcleo (este repo)

```bash
cd /path/to/moodle/local
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_proctor.git moodle_proctor
```

### 2 · Regla de cuestionario

```bash
cd /path/to/moodle/mod/quiz/accessrule
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_quizaccess_proctor.git moodle_proctor
```

### 3 · Bloque de curso

```bash
cd /path/to/moodle/blocks
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_block_proctor.git moodle_proctor
```

### 4 · Actualizar Moodle

**Administración del sitio → Notificaciones**

### 5 · Configurar almacenamiento y RUT

**Administración → Plugins locales → Moodle Proctor**

| Ajuste | Ejemplo |
|--------|---------|
| **Storage path** | `/mnt/storage/{moodlehost}` |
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
| **Plugin local** | Cédula, rostro, capturas del quiz, cola y resultados de análisis |
| **Python** | Solo lee la cola `analysis_queue/` y escribe `analysis_results/` (opcional) |
| **worker.json** | Moodle pasa la ruta resuelta a Python — **sin configurar dos veces** |

---

## Flujo de uso

```mermaid
flowchart TD
    A[Admin: almacenamiento + RUT + worker.json] --> B[Docente: bloque Moodle Proctor en curso]
    B --> C[Estudiante: verificación identidad cédula + OCR + rostro]
    C --> D[RUT guardado o comparado con perfil Moodle]
    D --> E[Docente: activa proctoring en cuestionario]
    E --> F[Estudiante: quiz con webcam + capturas + incidencias]
    F --> G[Docente: informes de supervisión]
    F -.-> H[Opcional: Python detecta múltiples rostros]
    H --> G
```

### Verificación de identidad (detalle)

```mermaid
flowchart LR
    S1[Paso 1: captura cédula] --> S2[Paso 1b: OCR RUT y nombre]
    S2 --> S3[Paso 2: liveness facial]
    S3 --> S4[Paso 3: revisión y envío]
    S4 --> S5[Perfil Moodle + enrollments/ en disco]
```

---

## Pantallas

| Pantalla | Ruta |
|----------|------|
| Ajustes | `/admin/settings.php?section=local_moodle_proctor_settings` |
| Informes | `/local/moodle_proctor/reports.php` |
| Verificación identidad | `/local/moodle_proctor/enrollment.php?courseid=ID` |
| Detalle sesión | `/local/moodle_proctor/session.php?id=ID` |

---

## Worker Python (opcional)

### Modo recomendado: Python embebido (v1.5+)

Desde la versión **1.5.0**, OpenCV viene dentro del plugin en `python/`. Moodle cron ejecuta el análisis **sin SSH ni systemd**:

1. Activar en admin: **Enable face analysis** + **Enable Python analysis queue** + **Use embedded Python worker**
2. El cron crea el venv en el primer arranque (`python/venv/`)
3. Requiere `proc_open` y `python3` en el servidor

Ver [python/README.md](python/README.md) y [ARCHITECTURE.md](ARCHITECTURE.md).

### Modo legacy: worker externo

Si desactiva **embedded Python**, puede usar [moodle_proctor_python](https://github.com/Johnrivera7/moodle_proctor_python/tree/MOODLE_52) con systemd. **No use ambos modos a la vez** sobre la misma cola.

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
| **`MOODLE_52`** | 5.2+ | 8.5+ | Activa |
| `MOODLE_45` | 4.5+ | 8.1+ | Mantenimiento |

Ver [BRANCHES.md](BRANCHES.md) · Guía de pruebas: [TESTING.md](TESTING.md)

---

## Licencia

GNU GPL v3 or later — [LICENSE](LICENSE)

## Soporte

- **Autor:** [John Rivera](https://github.com/Johnrivera7) · [johnriveragonzalez7@gmail.com](mailto:johnriveragonzalez7@gmail.com)
- **Issues:** https://github.com/Johnrivera7/moodle_proctor/issues
