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

Aplicar la **misma rama** en los 5 repositorios de la suite:

- `moodle_proctor`
- `moodle_quizaccess_proctor`
- `moodle_block_proctor`
- `moodle_proctor_python`
- `moodle_proctor_extension`

## Versiones del plugin

| Rama | Release | `$plugin->requires` |
|------|---------|---------------------|
| MOODLE_52 | 1.5.2-moodle52 | `2026042000` |
| MOODLE_50 | 1.5.2-moodle50 | `2025041400` |
| MOODLE_45 | 1.0.x-moodle45 | `2024100700` |

> **MOODLE_50** incluye las mismas funcionalidades que **MOODLE_52** (alertas live, Python embebido, sandbox, etc.).

## Migrar de 4.5 a 5.2

1. Actualizar Moodle core a 5.2+ (o instalar `MOODLE_50` en 5.0 / 5.1)
2. Actualizar PHP según rama (8.2+ para MOODLE_50, 8.5+ para MOODLE_52)
3. Reemplazar plugins con la rama correspondiente
4. Ejecutar **Notificaciones** (upgrade automático)
5. Verificar ruta de almacenamiento compartido y permisos (sin cambios en datos)

Los archivos en el disco compartido (`enrollments/`, `sessions/`) son **compatibles** entre ramas.
