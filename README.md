# Moodle Proctor

[![Moodle](https://img.shields.io/badge/Moodle-5.2%2B-orange?style=flat-square&logo=moodle)](https://moodle.org)
[![PHP](https://img.shields.io/badge/PHP-8.5%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![License](https://img.shields.io/badge/License-GPL--3.0-blue?style=flat-square)](LICENSE)
[![Branch](https://img.shields.io/badge/Branch-MOODLE__52-green?style=flat-square)](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_52)
[![Version](https://img.shields.io/badge/Version-1.4.1-informational?style=flat-square)](version.php)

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
| 🐍 | [**moodle_proctor_python**](https://github.com/Johnrivera7/moodle_proctor_python/tree/MOODLE_52) | Worker OpenCV | Mismo servidor o nodo con SFS |
| 🌐 | [**moodle_proctor_extension**](https://github.com/Johnrivera7/moodle_proctor_extension/tree/MOODLE_52) | Extensión Chrome MV3 | Navegador (opcional) |

> Instalar **en ese orden**. Python y extensión son **opcionales** — la verificación de identidad funciona solo con el navegador.

---

## Requisitos

| Requisito | Versión | Obligatorio |
|-----------|---------|:-----------:|
| Moodle | **5.2+** (`2026042000`) | ✅ |
| PHP | **8.5+** | ✅ |
| Extensiones PHP | `json`, `fileinfo`, `curl`, `mbstring` | ✅ |
| Disco compartido / ruta montada | Escritura por usuario web | ✅ |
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

```
Admin configura almacenamiento + RUT
       ↓
Docente añade bloque "Moodle Proctor" al curso
       ↓
Estudiante verifica identidad (cédula + OCR + rostro) desde móvil o PC
       ↓
RUT se guarda/compara con perfil Moodle
       ↓
Docente activa "Enable proctoring" en el cuestionario
       ↓
Estudiante intenta el quiz → webcam + capturas + incidencias
       ↓
Docente revisa Informes de supervisión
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

Puede instalarse **en el mismo servidor** que Moodle. **No hace falta configurar la ruta en Python**: al guardar ajustes, el plugin escribe `/var/lib/moodle_proctor/worker.json` y el servicio lo lee al iniciar.

```bash
sudo mkdir -p /var/lib/moodle_proctor
sudo chown www-data:www-data /var/lib/moodle_proctor
# Guardar ajustes en Moodle → el JSON se genera solo
sudo systemctl start moodle-proctor-worker   # sin --storage
```

Ver [moodle_proctor_python](https://github.com/Johnrivera7/moodle_proctor_python/tree/MOODLE_52).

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
