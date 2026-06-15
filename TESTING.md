# Guía de pruebas — Moodle Proctor (Moodle 5.2+)

Checklist para validar la suite en **Moodle 5.2+** con **PHP 8.5+**.

---

## Antes de empezar

- [ ] Moodle **5.2+** (`2026042000`) con HTTPS
- [ ] PHP **8.5+** con extensiones `json`, `fileinfo`, `mbstring`
- [ ] Rama Git **`MOODLE_52`** en los 3 plugins Moodle
- [ ] Carpeta SFS o `/tmp/moodle_proctor` escribible por el usuario web
- [ ] Cron Moodle activo
- [ ] Navegador Chrome/Edge/Firefox con webcam

### Clonar rama correcta

```bash
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_proctor.git
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_quizaccess_proctor.git
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_block_proctor.git
```

### SFS de prueba (desarrollo)

```bash
mkdir -p /tmp/moodle_proctor && chmod 777 /tmp/moodle_proctor
```

Configurar en admin: **Storage path** = `/tmp/moodle_proctor`

---

## Paso 1 — Instalar plugins

Orden: `local` → `quizaccess` → `block`

- [ ] Notificaciones sin errores
- [ ] Versión reportada: **1.1.0-moodle52**

---

## Paso 2 — Configuración admin

- [ ] Storage path OK
- [ ] Require enrollment = Sí
- [ ] Python / extensión = No (primera prueba)

---

## Paso 3–7

Ver pasos 3–7 en la guía equivalente de la rama MOODLE_45 (flujo idéntico).

---

## Python (opcional)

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
