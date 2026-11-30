---
name: feature-workflow
description: Flujo de trabajo para implementar una funcionalidad completa o corregir un bug en el proyecto (Laravel 12 + Filament v4 + SQL Server) - explorar, planificar, implementar y verificar con tests. Úsala siempre que el usuario pida añadir una funcionalidad, un módulo, un informe, un cambio que toque varios archivos o la base de datos, o arreglar un bug que no sea trivial.
---

# Flujo de trabajo: explorar, planificar, implementar, verificar

## 1. Explorar (solo lectura)

- Busca en el código cómo se resuelve algo parecido y **sigue esas convenciones**.
- Si Laravel Boost está disponible, usa su información de la aplicación (versiones, modelos, esquema) y su búsqueda de documentación en vez de adivinar.
- En un bug: reproduce primero y localiza la causa (logs, test que falle) antes de tocar código.

## 2. Planificar

Escribe un plan breve: archivos a crear o modificar, migraciones, Policies, tests y riesgos.
- Si el cambio toca **más de 3 archivos o la base de datos**, presenta el plan y **espera confirmación**.
- Si faltan datos de negocio (reglas, campos, permisos), pregunta una sola vez, agrupando las dudas.

## 3. Implementar

- Pasos pequeños; una cosa a la vez.
- Usa las skills específicas: `filament-resource`, `filament-v4-conventions`, `sqlserver-laravel`.
- **Documenta a medida que escribes** (skill `code-documentation`), no al final.
- No instales paquetes nuevos sin preguntar. No modifiques `.env`. No hagas commits salvo que se pida.
- Cualquier comando que modifique la BD sigue las reglas de seguridad de `sqlserver-laravel`.

## 4. Verificar

1. `vendor/bin/pint --dirty`
2. Tests relacionados (skill `filament-pest-tests`); en un bug, el test que lo reproducía debe pasar.
3. Si es posible, comprueba la pantalla afectada del panel y los logs en busca de errores.
4. Documentación: repasa la lista de comprobación de `code-documentation` (código documentado y `docs/<modulo>.md` si procede).

## 5. Cerrar

Resume en pocas líneas: qué cambió, qué archivos, qué documentación se añadió o actualizó, cómo probarlo a mano y qué queda pendiente o dudoso. Sugiere pasar `laravel-code-review` antes del merge.
