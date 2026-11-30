---
name: filament-resource
description: Flujo paso a paso para crear o modificar un Resource de Filament v4 (CRUD completo del panel admin) con su formulario, tabla, relaciones, policy y tests. Úsala siempre que el usuario pida "crear un CRUD", "una pantalla de administración", "un Resource", "gestionar la tabla X en el panel", añadir campos/columnas/filtros o un RelationManager, aunque no mencione la palabra Resource.
---

# Crear o modificar un Resource de Filament

Antes de empezar, aplica las skills `filament-v4-conventions` y `code-documentation`. Si hay que crear o cambiar tablas en la base de datos, aplica también `sqlserver-laravel`.

## Flujo

1. **Entender el modelo**: ¿existe el Model y la tabla? Lista columnas, tipos, relaciones y qué campos son obligatorios. Si falta algo, propónlo antes de generar.
2. **Generar** (siempre sin interacción):
   ```bash
   php artisan make:filament-resource Product --generate --no-interaction
   ```
   Añade `--soft-deletes` si el modelo usa `SoftDeletes`, `--view` si se quiere página de solo lectura y `--panel=admin` si hay varios paneles. `--simple` crea un Resource modal (sin páginas separadas).
3. **Ajustar lo generado**: el formulario va en `Schemas/ProductForm.php` y la tabla en `Tables/ProductsTable.php`. Revisa tipos de campo, validaciones, etiquetas y orden. Mira `references/resource-skeleton.md` para un ejemplo de referencia.
4. **Relaciones**: `Select::make('x_id')->relationship(...)` para belongsTo. Para hasMany usa un RelationManager:
   ```bash
   php artisan make:filament-relation-manager ProductResource variants name --no-interaction
   ```
5. **Autorización**: crea o revisa la Policy del modelo. Sin policy, cualquiera con acceso al panel puede todo.
6. **Rendimiento en tablas**:
   - Las columnas de relación (`category.name`) se cargan con eager loading automáticamente; si usas accessors que tocan relaciones, añade `->modifyQueryUsing(fn ($q) => $q->with([...]))`.
   - `searchable()` solo en columnas razonables; en SQL Server no busques sobre columnas `nvarchar(max)`.
   - Define siempre un `defaultSort`.
7. **Tests**: genera los tests con la skill `filament-pest-tests`.
8. **Documentación**: documenta el Resource (entidad que gestiona y permisos), la lógica reactiva o las consultas personalizadas, y crea o actualiza `docs/<modulo>.md` si es un módulo nuevo (skill `code-documentation`).
9. **Verificación**: `vendor/bin/pint --dirty` y los tests del Resource. Resume al usuario qué archivos se crearon y cómo probarlo en el panel.

## Reglas

- No cambies el modelo ni las migraciones sin avisar.
- No añadas paquetes nuevos sin preguntar.
- Textos de interfaz en el idioma del proyecto (usa `->label()` o ficheros de traducción si ya existen).
