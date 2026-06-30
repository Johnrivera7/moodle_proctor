# Ramas de Moodle Proctor

Este proyecto mantiene **ramas paralelas** según la versión de Moodle.

## Elegir rama

| Tu Moodle | Rama Git | PHP recomendado |
|-----------|----------|-----------------|
| **5.2, 5.3+** | `MOODLE_52` | **8.5+** |
| **5.0, 5.1** | `MOODLE_50` | **8.2+** |
| **4.5 LTS** | `MOODLE_45` | 8.1+ |

## Clonar la rama correcta

```bash
# Moodle 5.2+
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_proctor.git

# Moodle 5.0 / 5.1
git clone -b MOODLE_50 https://github.com/Johnrivera7/moodle_proctor.git

# Moodle 4.5 LTS
git clone -b MOODLE_45 https://github.com/Johnrivera7/moodle_proctor.git
```

Aplicar la **misma rama** en los repositorios de la suite:

- `moodle_proctor`
- `moodle_quizaccess_proctor`
- `moodle_block_proctor`
- `moodle_proctor_python` (opcional, legacy)
- `moodle_proctor_extension` (opcional)

## Versiones del plugin

| Rama | Release | `$plugin->requires` |
|------|---------|---------------------|
| MOODLE_52 | 1.5.2-moodle52 | `2026042000` |
| MOODLE_50 | 1.5.2-moodle50 | `2025041400` |
| MOODLE_45 | 1.0.x-moodle45 | `2024100700` |

> **MOODLE_50** incluye las mismas funcionalidades que **MOODLE_52** (alertas live, Python embebido, sandbox, etc.), con `$plugin->requires` ajustado a Moodle 5.0.

## Migrar entre ramas

### De 4.5 a 5.0+

1. Actualizar Moodle core
2. Reemplazar plugins con rama `MOODLE_50` o `MOODLE_52` según versión
3. Ejecutar **Notificaciones**
4. Verificar storage y permisos

### De 5.0 / 5.1 a 5.2+

1. Actualizar Moodle core a 5.2+
2. Actualizar PHP a 8.5+ si aplica
3. Reemplazar plugins con rama `MOODLE_52`
4. Ejecutar **Notificaciones**

Los archivos en disco compartido (`enrollments/`, `sessions/`) son **compatibles** entre ramas.
