# Guía de pruebas — Moodle Proctor

Checklist para validar la suite antes de producción.

---

## Antes de empezar

- [ ] Moodle **4.5+** con HTTPS (o localhost con permiso de cámara)
- [ ] PHP **8.1+** con extensiones `json`, `fileinfo`
- [ ] Carpeta SFS o local de prueba escribible por el usuario web
- [ ] Cron Moodle activo (`php admin/cli/cron.php`)
- [ ] Navegador **Chrome/Edge/Firefox** con webcam

### Ruta SFS de prueba (sin Huawei)

En desarrollo puedes usar una carpeta local:

```bash
mkdir -p /tmp/moodle_proctor
chmod 777 /tmp/moodle_proctor   # solo en dev
```

Configurar en admin: **Storage path** = `/tmp/moodle_proctor`

---

## Paso 1 — Instalar plugins

```bash
# Orden obligatorio
local/moodle_proctor
mod/quiz/accessrule/moodle_proctor
blocks/moodle_proctor
```

- [ ] **Notificaciones** sin errores SQL
- [ ] Los 3 plugins aparecen en **Administración → Plugins**

---

## Paso 2 — Configuración admin

**Administración → Plugins locales → Moodle Proctor**

- [ ] Storage path configurado y escribible
- [ ] Capture interval = `30`
- [ ] Require enrollment = **Sí**
- [ ] Python analysis = **No** (primera prueba)
- [ ] Browser extension = **No** (primera prueba)

---

## Paso 3 — Curso de prueba

1. Crear curso con un estudiante matriculado
2. Añadir bloque **Moodle Proctor**
3. Crear un cuestionario simple (2 preguntas)

- [ ] Bloque muestra "Almacenamiento configurado"
- [ ] Bloque muestra "Enrollment pendiente" para el estudiante

---

## Paso 4 — Enrollment (como estudiante)

Ir a `/local/moodle_proctor/enrollment.php?courseid=ID`

- [ ] Se muestra texto de consentimiento
- [ ] Webcam pide permiso y muestra video
- [ ] Botón "Capturar foto" funciona
- [ ] Checkbox consentimiento + Guardar → mensaje éxito
- [ ] Bloque del curso muestra "Enrollment completo"
- [ ] Archivo creado en `{SFS}/enrollments/{userid}/.../reference.jpg`

---

## Paso 5 — Activar proctoring en quiz (como docente)

**Editar cuestionario → Restricciones extra en los intentos**

- [ ] **Enable proctoring** = Sí
- [ ] Guardar sin errores

---

## Paso 6 — Intentar quiz (como estudiante)

- [ ] Preflight: checkbox consentimiento obligatorio
- [ ] Al iniciar intento aparece miniatura webcam (esquina)
- [ ] Tras ~30 s aparecen archivos en `{SFS}/sessions/.../snap_0001.jpg`
- [ ] Cambiar de pestaña → incidencia registrada (revisar informe)
- [ ] Entregar cuestionario sin error

---

## Paso 7 — Informes (como docente)

**Informes de supervisión** o `/local/moodle_proctor/reports.php`

- [ ] Aparece la sesión del intento
- [ ] Detalle muestra incidencias y miniaturas de capturas

---

## Paso 8 — Python worker (opcional)

```bash
git clone -b MOODLE_45 https://github.com/Johnrivera7/moodle_proctor_python.git
pip install -r requirements.txt
python worker.py --storage /tmp/moodle_proctor --once
```

En Moodle: activar **Python analysis queue**

- [ ] Jobs en `analysis_queue/` se procesan
- [ ] Resultados en `analysis_results/`
- [ ] Tarea programada actualiza `facecount` en informe

---

## Paso 9 — Extensión (opcional)

Cargar [moodle_proctor_extension](https://github.com/Johnrivera7/moodle_proctor_extension) en Chrome.

En Moodle: activar **Require browser extension** en quiz y sitio.

- [ ] Ctrl+C bloqueado durante intento
- [ ] Cambio de pestaña reforzado

---

## Problemas frecuentes

| Síntoma | Solución |
|---------|----------|
| Quiz no pide cámara | Verificar HTTPS y permisos del navegador |
| No se guardan capturas | Revisar permisos SFS (`www-data`) |
| "Storage not configured" | Ruta incorrecta o no montada en todos los nodos |
| Enrollment bloquea quiz | Completar enrollment o desactivar "Require enrollment" |
| Capturas vacías | Aceptar permiso webcam antes del intento |

---

## Pendiente para Marketplace

- [ ] Tests PHPUnit
- [ ] `grunt amd` en plugins con JavaScript
- [ ] Plugin validator oficial Moodle
- [ ] Capturas de pantalla para moodle.org
