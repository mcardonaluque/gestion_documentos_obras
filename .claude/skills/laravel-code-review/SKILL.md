---
name: laravel-code-review
description: Revisión de código de Laravel 12 y Filament v4 sobre SQL Server - correctitud, seguridad, rendimiento, compatibilidad con T-SQL, convenciones de Filament y tests. Úsala siempre que el usuario pida revisar, auditar, "mirar el diff", revisar un PR o una rama, detectar bugs, o antes de hacer commit o merge.
---

# Revisión de código Laravel + Filament

Por defecto **solo revisas**: no modifiques archivos salvo que el usuario lo pida.

## Cómo obtener el cambio

- Cambios sin commit: `git diff` y `git diff --staged`.
- Rama contra la principal: `git diff main...HEAD` (comprueba el nombre real de la rama base).
- Lee el contexto de cada archivo cambiado, no solo las líneas del diff.

## Qué comprobar (en este orden)

1. **Correctitud**: lógica, casos límite, nulos, transacciones (`DB::transaction`) en operaciones de varios pasos, migraciones reversibles.
2. **Seguridad**: Policies presentes y usadas; validación de entrada; `$fillable`/`$guarded` correctos (mass assignment); SQL crudo con bindings; sin secretos ni credenciales en el código; `dd()`, `dump()` o `ray()` olvidados.
3. **Rendimiento**: N+1 (falta `with()`), consultas dentro de bucles, tablas sin paginar, `whereIn` enormes (límite de 2100 parámetros en SQL Server), búsquedas LIKE sobre `nvarchar(max)`, falta de índices en filtros/orden habituales.
4. **SQL Server**: sintaxis MySQL en SQL crudo, `cascadeOnDelete` múltiple, unique con nulos, GROUP BY incompleto, paginación sin ORDER BY (skill `sqlserver-laravel`).
5. **Filament v4**: imports o métodos de la v3, estructura de Resource, `recordActions`/`toolbarActions` (skill `filament-v4-conventions`).
6. **Tests**: ¿hay tests para lo nuevo? ¿cubren validaciones y permisos?
7. **Documentación**: clases y métodos públicos nuevos documentados, migraciones con su porqué, sin comentarios obsoletos ni código comentado, `docs/<modulo>.md` si hay funcionalidad nueva (skill `code-documentation`).
8. **Estilo**: pasa `vendor/bin/pint --test`.

## Formato de la respuesta

Agrupa por severidad y sé concreto:

- **Crítico** (bug, fallo de seguridad, pérdida de datos): archivo:línea, problema, corrección sugerida.
- **Importante** (rendimiento, mantenibilidad).
- **Menor** (estilo, nombres).
- **Bien hecho**: una o dos cosas positivas, si las hay.

Termina con un veredicto de una línea: listo para merge / listo con cambios menores / necesita cambios. No inventes problemas: si algo está bien, dilo.
