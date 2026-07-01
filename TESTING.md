# Guía de pruebas — Moodle Proctor (Moodle 5.2+)

Checklist para validar la suite en **Moodle 5.2+** con **PHP 8.5+** — versión **1.5.2**.

---

## Antes de empezar

- [ ] Moodle **5.2+** con **HTTPS** (obligatorio para webcam en móvil)
- [ ] PHP **8.5+** con `json`, `fileinfo`, `mbstring`, `curl`
- [ ] Rama **`MOODLE_52`** en los 3 plugins Moodle
- [ ] Storage escribible (dev: `/tmp/moodle_proctor`)
- [ ] Cron Moodle activo (respaldo análisis + email cola)
- [ ] `python3` y `proc_open` habilitados (análisis facial embebido)
- [ ] PC o celular con cámara (Chrome / Safari / Firefox)

### Clonar

```bash
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_proctor.git
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_quizaccess_proctor.git
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_block_proctor.git
```

---

## Paso 1 — Instalar plugins

Orden: `local/moodle_proctor` → `mod/quiz/accessrule/moodle_proctor` → `blocks/moodle_proctor`

- [ ] **Administración → Notificaciones** sin errores
- [ ] Versión **1.5.2-moodle52**

---

## Paso 2 — Ajustes admin

**Administración → Plugins locales → Moodle Proctor**

- [ ] **Checklist del servidor** — PHP, extensiones, storage y **Google Cloud Vision** en verde
- [ ] **Google Cloud Vision** — clave API configurada, región `global` (recomendado)
- [ ] Salida HTTPS del servidor hacia `vision.googleapis.com` (sin timeout)
- [ ] **Campo RUT** — mensaje *creado* o *ya existía (no duplicado)*
- [ ] Storage path OK
- [ ] Enable face analysis + Python queue + **Embedded Python** = Sí
- [ ] Immediate analysis + Live alerts = Sí
- [ ] Require enrollment = Sí

Enlaces en la misma página:

- [ ] [Probar verificación identidad](/local/moodle_proctor/enrollment.php)
- [ ] [Sandbox proctoring](/local/moodle_proctor/sandbox.php)

---

## Paso 3 — Sandbox (admin, sin quiz)

`/local/moodle_proctor/sandbox.php` — requiere capacidad `local/moodle_proctor:manage`

- [ ] Webcam activa
- [ ] **Capturar y analizar** — respuesta (rostros detectados)
- [ ] Dos personas en cuadro → alerta **múltiples rostros** + cajas rojas
- [ ] **Simular pestaña oculta** → banner crítico
- [ ] **Simular copiar** → banner crítico

---

## Paso 4 — Verificación identidad (cédula + rostro)

Recomendado: **celular** con HTTPS, cámara trasera.

`/local/moodle_proctor/enrollment.php?courseid=ID`

- [ ] Consentimiento + inicio
- [ ] Cédula en marco (foto, RUT, nombres visibles) — captura auto o **Capturar ahora**
- [ ] OCR Google Vision (~2 s) — RUT y nombre leídos (`engine: google-vision` en debug)
- [ ] Confirmar o corregir RUT/nombre manualmente si OCR incompleto
- [ ] Si perfil tiene RUT → aviso y comparación
- [ ] Liveness (acercar / alejar / girar)
- [ ] Envío OK → enrollment completo

---

## Paso 5 — Quiz supervisado (flujo real)

- [ ] Bloque Moodle Proctor en curso
- [ ] Estudiante con enrollment completo
- [ ] Cuestionario con regla **Moodle Proctor**
- [ ] Intento: webcam + capturas periódicas
- [ ] Alertas live si hay incidencia
- [ ] Informes: sesión, snapshots, incidencias

---

## Paso 6 — Respaldo cron / cola

- [ ] Desactivar temporalmente análisis inmediato → jobs quedan en cola
- [ ] Ejecutar cron → jobs procesados
- [ ] (Opcional) Simular cola estancada → email admin

---

## Python legacy (solo si embedded = No)

Ver [moodle_proctor_python README](https://github.com/Johnrivera7/moodle_proctor_python/blob/MOODLE_52/README.md).

---

## Referencia

- [README.md](README.md) — instalación y arquitectura
- [ARCHITECTURE.md](ARCHITECTURE.md) — detalle técnico
