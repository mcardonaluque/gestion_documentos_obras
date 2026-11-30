---
name: filament-v4-conventions
description: Reglas obligatorias para escribir o modificar código de Filament v4 (4.15.x) sobre Laravel 12 - namespaces, estructura de Resources, tablas, formularios, acciones y errores típicos heredados de la v3. Úsala SIEMPRE que se toque cualquier archivo de app/Filament o cuando el usuario mencione Filament, panel admin, Resource, RelationManager, widget, formulario, tabla, acción, infolist o página de panel, aunque no diga "v4".
---

# Filament v4 - convenciones del proyecto

Stack: PHP 8.2+, Laravel 12, Filament 4.15.x, SQL Server. Tu conocimiento mezcla v3 y v4: **ante la duda no asumas**. Consulta la herramienta de búsqueda de documentación de Laravel Boost (si está disponible) o lee el código real en `vendor/filament/`.

## Namespaces (error nº 1 de los modelos)

| Qué | Namespace correcto en v4 |
|---|---|
| Schema de formulario/infolist | `Filament\Schemas\Schema` |
| Layout: Section, Grid, Tabs, Wizard, Fieldset, Split | `Filament\Schemas\Components\*` |
| Campos: TextInput, Select, Toggle, DatePicker, FileUpload... | `Filament\Forms\Components\*` |
| Entradas de infolist: TextEntry... | `Filament\Infolists\Components\*` |
| Columnas de tabla | `Filament\Tables\Columns\*` |
| Filtros | `Filament\Tables\Filters\*` |
| Acciones (de tabla, de página y de formulario) | `Filament\Actions\*` |
| Utilidades Get / Set | `Filament\Schemas\Components\Utilities\Get` / `Set` |
| Iconos | `Filament\Support\Icons\Heroicon` (enum) |

**Nunca uses** (son v3): `Filament\Forms\Form`, `Filament\Tables\Actions\*`, `Filament\Forms\Components\Section`, `Filament\Forms\Get`, `Filament\Forms\Set`.

## Estructura de un Resource

`php artisan make:filament-resource` genera una carpeta por Resource:

```
app/Filament/Resources/Products/
├── ProductResource.php
├── Pages/            (ListProducts, CreateProduct, EditProduct, ViewProduct)
├── Schemas/          (ProductForm, ProductInfolist)
├── Tables/           (ProductsTable)
└── RelationManagers/
```

- `ProductResource::form(Schema $schema): Schema` delega en `ProductForm::configure($schema)`.
- `ProductResource::table(Table $table): Table` delega en `ProductsTable::configure($table)`.
- No metas todo el formulario y la tabla dentro de la clase Resource.

## Tablas

- `->recordActions([...])` (antes `actions()`).
- `->toolbarActions([BulkActionGroup::make([DeleteBulkAction::make()])])` (antes `bulkActions()`).
- `->filters([...])`, `->defaultSort('campo', 'desc')`.

## Detalles que suelen fallar

- Propiedades de navegación tipadas así: `protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;` y `$navigationGroup` como `string|UnitEnum|null`.
- Si un `Section`/`Grid` se ve estrecho en el formulario, añade `->columnSpanFull()`.
- `FileUpload` e `ImageColumn`: define `disk()` y `visibility()` explícitamente; no confíes en los valores por defecto.
- Autorización: Filament usa las Policies de Laravel. Todo Resource nuevo debe tener su Policy (`php artisan make:policy ProductPolicy --model=Product`).
- Prefiere schemas y componentes de Filament antes que vistas Blade propias. No publiques ni edites vistas de `vendor/`.
- Después de actualizar Filament con Composer: `php artisan filament:upgrade`.
- Relaciones en formularios: `Select::make('category_id')->relationship('category', 'name')->searchable()->preload()`.
- Unicidad al editar: `->unique(ignoreRecord: true)`.

## Antes de dar la tarea por terminada

1. `vendor/bin/pint --dirty`
2. Ejecuta los tests relacionados (skill `filament-pest-tests`).
3. Revisa que no queden imports de la v3.
4. Documenta el código nuevo o modificado (skill `code-documentation`).
