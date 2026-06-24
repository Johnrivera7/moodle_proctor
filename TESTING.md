# Guía de pruebas — Moodle Proctor (Moodle 5.2+)

Checklist para validar la suite en **Moodle 5.2+** con **PHP 8.5+** — versión **1.4.0**.

---

## Antes de empezar

- [ ] Moodle **5.2+** (`2026042000`) con **HTTPS**
- [ ] PHP **8.5+** con extensiones `json`, `fileinfo`, `mbstring`
- [ ] Rama Git **`MOODLE_52`** en los 3 plugins Moodle
- [ ] Ruta de storage escribible (ej. `/tmp/moodle_proctor` o `/mnt/proctoring/{moodlehost}`)
- [ ] Cron Moodle activo
- [ ] Navegador móvil o PC con cámara (Chrome, Safari, Firefox)

### Clonar rama correcta

```bash
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_proctor.git
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_quizaccess_proctor.git
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_block_proctor.git
```

### Storage de prueba (desarrollo)

```bash
mkdir -p /tmp/moodle_proctor && chmod 777 /tmp/moodle_proctor
```

Configurar en admin: **Storage path** = `/tmp/moodle_proctor`

---

## Paso 1 — Instalar plugins

Orden: `local` → `quizaccess` → `block`

- [ ] Notificaciones sin errores
- [ ] Versión reportada: **1.4.0-moodle52**

---

## Paso 2 — Configuración admin

- [ ] Storage path OK (estado verde en ajustes)
- [ ] Campo RUT detectado o creado
- [ ] Comparar RUT / sincronizar desde cédula = Sí
- [ ] Require enrollment = Sí
- [ ] Python / extensión = No (primera prueba)

---

## Paso 3 — Verificación de identidad

- [ ] Bloque del curso → **Verificar identidad**
- [ ] Captura cédula (cámara trasera en móvil)
- [ ] OCR lee RUT y nombre (o ingreso manual)
- [ ] Liveness facial (acercarse / alejarse)
- [ ] RUT guardado en perfil si estaba vacío

---

## Paso 4 — Quiz supervisado

- [ ] Activar proctoring en un cuestionario
- [ ] Intento con webcam y capturas
- [ ] Informes muestran sesión e incidencias

---

## Python (opcional, mismo servidor)

Ver [moodle_proctor_python README](https://github.com/Johnrivera7/moodle_proctor_python/blob/MOODLE_52/README.md).

```bash
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_proctor_python.git
pip install -r requirements.txt
python worker.py --storage /tmp/moodle_proctor --once
```

---

## Pendiente Marketplace

- [ ] Tests PHPUnit en Moodle 5.2
- [ ] Plugin validator oficial
- [ ] Capturas moodle.org
