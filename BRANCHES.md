# Ramas de Moodle Proctor

Este proyecto mantiene **ramas paralelas** según la versión de Moodle.

## Elegir rama

| Tu Moodle | Rama Git | PHP |
|-----------|----------|-----|
| **5.3** | `MOODLE_53` | **8.3+** |
| **5.2** | `MOODLE_52` | **8.5+** |
| **5.0, 5.1** | `MOODLE_50` | **8.2+** |
| **4.5 LTS** | `MOODLE_45` | 8.1+ |

## Clonar la rama correcta

```bash
# Moodle 5.3
git clone -b MOODLE_53 https://github.com/Johnrivera7/moodle_proctor.git

# Moodle 5.2
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_proctor.git

# Moodle 5.0 / 5.1
git clone -b MOODLE_50 https://github.com/Johnrivera7/moodle_proctor.git

# Moodle 4.5 LTS
git clone -b MOODLE_45 https://github.com/Johnrivera7/moodle_proctor.git
```

Aplicar la **misma rama** en los 5 repositorios de la suite:

- `moodle_proctor`
- `moodle_quizaccess_proctor`
- `moodle_block_proctor`
- `moodle_proctor_python`
- `moodle_proctor_extension`

## Versiones del plugin

| Rama | Release | `$plugin->requires` |
|------|---------|---------------------|
| MOODLE_53 | 1.6.4-moodle53 | `2026100500` |
| MOODLE_52 | 1.6.3-moodle52 | `2026042000` |
| MOODLE_50 | 1.5.2-moodle50 | `2025041400` |
| MOODLE_45 | 1.0.x-moodle45 | `2024100700` |

La rama **MOODLE_53** añade identidad del cuestionario con OpenCV local (sin Rekognition) y bloqueo del navegador durante el intento.

## Migrar de 5.2 a 5.3

1. Actualizar Moodle core a 5.3 (PHP 8.3+).
2. Cambiar los cinco repositorios a la rama `MOODLE_53`.
3. Ejecutar **Notificaciones** (upgrade automático).
4. Verificar la ruta de almacenamiento y el venv de Python.

Los archivos en disco (`enrollments/`, `sessions/`) son **compatibles** entre ramas.
