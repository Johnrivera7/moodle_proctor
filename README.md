# Moodle Proctor

[![Moodle](https://img.shields.io/badge/Moodle-5.2%2B-orange?style=flat-square&logo=moodle)](https://moodle.org)
[![PHP](https://img.shields.io/badge/PHP-8.5%2B-777BB4?style=flat-square&logo=php&logoColor=white)](https://www.php.net)
[![License](https://img.shields.io/badge/License-GPL--3.0-blue?style=flat-square)](LICENSE)
[![Branch](https://img.shields.io/badge/Branch-MOODLE__52-green?style=flat-square)](https://github.com/Johnrivera7/moodle_proctor/tree/MOODLE_52)
[![Version](https://img.shields.io/badge/Version-1.1.0-informational?style=flat-square)](version.php)
[![Status](https://img.shields.io/badge/Status-Manual%20testing-yellow?style=flat-square)](#-checklist-de-pruebas)

Plugin **libre (GPL-3.0+)** de supervisión remota para Moodle. Alternativa open source con almacenamiento en **disco compartido (Huawei SFS)**, worker **Python** separado y extensión **Chromium** opcional.

| | |
|---|---|
| **Autor** | [John Rivera](https://github.com/Johnrivera7) |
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
| 🐍 | [**moodle_proctor_python**](https://github.com/Johnrivera7/moodle_proctor_python/tree/MOODLE_52) | Worker OpenCV | Servidor Huawei |
| 🌐 | [**moodle_proctor_extension**](https://github.com/Johnrivera7/moodle_proctor_extension/tree/MOODLE_52) | Extensión Chrome MV3 | Navegador estudiante |

> Instalar **en ese orden**. Python y extensión son **opcionales** para la primera prueba.

---

## Requisitos

| Requisito | Versión | Obligatorio |
|-----------|---------|:-----------:|
| Moodle | **5.2+** (`2026042000`) | ✅ |
| PHP | **8.5+** | ✅ |
| Extensiones PHP | `json`, `fileinfo`, `curl`, `mbstring` | ✅ |
| Disco compartido (SFS) | Montado en todos los nodos web | ✅ |
| Python | **3.9+** + OpenCV | ⚪ Opcional |
| Chromium + extensión | MV3 1.1+ | ⚪ Opcional |
| HTTPS | Recomendado (webcam) | ⚠️ Fuerte |

---

## Características

- ✅ **Enrollment de proctoring** — consentimiento GDPR + foto de referencia
- ✅ **Almacenamiento SFS** — ruta configurable, sin S3 ni blobs en BD
- ✅ **Captura webcam** durante cuestionarios (intervalo configurable)
- ✅ **Incidencias** — pestaña oculta, foco, cámara, copiar/pegar
- ✅ **Informes** por curso, usuario y sesión
- ✅ **Página instalación extensión** — enlace Chrome Web Store
- ✅ **Cola Python** — detección multi-cara (repo separado)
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

### 5 · Configurar almacenamiento

**Administración → Plugins locales → Moodle Proctor**

| Ajuste | Ejemplo |
|--------|---------|
| **Storage path** | `/mnt/huawei-sfs/proctor` |
| **Capture interval** | `30` segundos |
| **Chrome Web Store URL** | URL extensión no listada (opcional) |

```bash
sudo mkdir -p /mnt/huawei-sfs/proctor
sudo chown www-data:www-data /mnt/huawei-sfs/proctor
sudo chmod 770 /mnt/huawei-sfs/proctor
```

---

## Uso

```
Admin configura SFS
       ↓
Docente añade bloque "Moodle Proctor" al curso
       ↓
Estudiante completa enrollment (consentimiento + foto)
       ↓
Estudiante instala extensión (si está habilitada)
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
| Enrollment | `/local/moodle_proctor/enrollment.php?courseid=ID` |
| Instalar extensión | `/local/moodle_proctor/extension_install.php?courseid=ID` |
| Detalle sesión | `/local/moodle_proctor/session.php?id=ID` |

---

## Ramas del proyecto

| Rama | Moodle | PHP | Estado |
|------|--------|-----|--------|
| **`MOODLE_52`** | 5.2+ | 8.5+ | Activa |
| `MOODLE_45` | 4.5+ | 8.1+ | Mantenimiento |

Ver [BRANCHES.md](BRANCHES.md) para elegir rama.

---

## ✅ Checklist de pruebas

Guía completa: [TESTING.md](TESTING.md)

| # | Prueba | Estado |
|---|--------|--------|
| 1 | Instalar 3 plugins en Moodle 5.2 | Probar |
| 2 | Configurar SFS escribible | Probar |
| 3 | Enrollment + foto | Probar |
| 4 | Quiz con proctoring | Probar |
| 5 | Informes e incidencias | Probar |
| 6 | Python worker | Opcional |
| 7 | Extensión Chrome | Opcional |
| 8 | PHPUnit / Marketplace | Pendiente |

---

## Licencia

GNU GPL v3 or later — [LICENSE](LICENSE)

## Soporte

🐛 [Issues](https://github.com/Johnrivera7/moodle_proctor/issues)
