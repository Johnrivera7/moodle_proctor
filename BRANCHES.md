# Ramas de Moodle Proctor

Este proyecto mantiene **ramas paralelas** según la versión de Moodle.

## Elegir rama

| Tu Moodle | Rama Git | PHP recomendado |
|-----------|----------|-----------------|
| **5.2, 5.3+** | `MOODLE_52` | **8.5+** |
| **4.5 LTS** | `MOODLE_45` | 8.1+ |

## Clonar la rama correcta

```bash
# Moodle 5.2+
git clone -b MOODLE_52 https://github.com/Johnrivera7/moodle_proctor.git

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
| MOODLE_52 | 1.1.0-moodle52 | `2026042000` |
| MOODLE_45 | 1.0.x-moodle45 | `2024100700` |

## Migrar de 4.5 a 5.2

1. Actualizar Moodle core a 5.2+
2. Actualizar PHP a 8.5+
3. Reemplazar plugins con rama `MOODLE_52`
4. Ejecutar **Notificaciones** (upgrade automático)
5. Verificar ruta de almacenamiento compartido y permisos (sin cambios en datos)

Los archivos en el disco compartido (`enrollments/`, `sessions/`) son **compatibles** entre ramas.
