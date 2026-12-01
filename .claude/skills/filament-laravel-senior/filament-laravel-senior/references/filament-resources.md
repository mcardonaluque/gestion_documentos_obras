# Filament 4.x: Resources, formularios, tablas, infolists y acciones

Verifica siempre los namespaces contra la versión instalada: Filament 4 reorganizó varios (los componentes de layout viven en `Filament\Schemas\Components`, y las acciones son unificadas en `Filament\Actions`). Si el proyecto muestra otra estructura, adáptate a ella.

## Contenido
1. Estructura de un Resource
2. Schemas reutilizables (formulario e infolist)
3. Tabla
4. Acciones
5. Eager loading
6. Qué evitar

## 1. Estructura de un Resource

```
app/Filament/Resources/Orders/
├── OrderResource.php
├── Pages/
│   ├── ListOrders.php
│   ├── CreateOrder.php
│   └── EditOrder.php
├── Schemas/
│   ├── OrderForm.php
│   └── OrderInfolist.php
└── Tables/
    └── OrdersTable.php
```

El Resource solo delega:

```php
<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders;

use App\Filament\Resources\Orders\Schemas\OrderForm;
use App\Filament\Resources\Orders\Schemas\OrderInfolist;
use App\Filament\Resources\Orders\Tables\OrdersTable;
use App\Models\Order;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Recurso de administración de pedidos. Solo declara la UI y delega.
 */
final class OrderResource extends Resource
{
    protected static ?string $model = Order::class;

    public static function form(Schema $schema): Schema
    {
        return OrderForm::configure($schema);
    }

    public static function infolist(Schema $schema): Schema
    {
        return OrderInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return OrdersTable::configure($table);
    }

    /** @return Builder<Order> */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['customer']);
    }

    /** @return array<string, class-string<\Filament\Resources\Pages\Page>> */
    public static function getPages(): array
    {
        return [
            'index' => Pages\ListOrders::route('/'),
            'create' => Pages\CreateOrder::route('/create'),
            'edit' => Pages\EditOrder::route('/{record}/edit'),
        ];
    }
}
```

## 2. Schemas reutilizables

```php
<?php

declare(strict_types=1);

namespace App\Filament\Resources\Orders\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

/**
 * Esquema de formulario de pedidos, reutilizable en páginas, modales y relation managers.
 */
final class OrderForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Datos del pedido')->schema([
                Select::make('customer_id')
                    ->relationship('customer', 'name')
                    ->searchable()
                    ->preload()
                    ->required(),
                Textarea::make('notes')->maxLength(1000),
            ]),
        ]);
    }
}
```

Consejos:
- Si un grupo de campos se repite, extráelo a un método estático `fields(): array` y documenta el retorno con `@return list<\Filament\Schemas\Components\Component>`.
- Las reglas de validación complejas van en Rule objects (ver `validacion-seguridad.md`), no en closures.

## 3. Tabla

```php
final class OrdersTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('id')->sortable(),
                TextColumn::make('customer.name')->searchable()->sortable(),
                TextColumn::make('status')->badge(),
                TextColumn::make('created_at')->dateTime()->sortable(),
            ])
            ->defaultSort('created_at', 'desc')
            ->recordActions([
                ViewAction::make(),
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([DeleteBulkAction::make()]),
            ]);
    }
}
```

Las columnas ordenables/buscables deben tener índice en BD (ver `sqlserver.md`).

## 4. Acciones

La acción solo recoge datos y delega en una Action de dominio:

```php
Action::make('approve')
    ->label('Aprobar')
    ->requiresConfirmation()
    ->authorize('approve')
    ->action(fn (Order $record) => app(ApproveOrder::class)->execute($record));
```

- Si la closure supera una línea o dos, muévela a una clase `Filament/.../Actions/ApproveOrderAction.php` que devuelva la `Action` configurada.
- `app()` en el borde de la UI es aceptable porque Filament no inyecta por constructor; la lógica vive en la Action inyectable.

## 5. Eager loading

- En el Resource: `getEloquentQuery()` con `->with([...])` para las relaciones usadas en columnas.
- En la tabla: `->modifyQueryUsing(fn (Builder $query) => $query->with('customer'))` si la tabla se reutiliza fuera del Resource.
- Para contadores: `withCount()` / `withSum()` en lugar de calcular en la columna.
- Revisa columnas con notación `relacion.campo`: cada una exige la relación cargada.

## 6. Qué evitar

- Consultas o cálculos dentro de `->state(fn ...)` / `->formatStateUsing(fn ...)` sin eager loading.
- Closures de más de 3-4 líneas en el Resource.
- Duplicar el mismo schema entre página de creación y edición.
- Lógica de negocio en `mutateFormDataBeforeCreate`/`afterSave`: delega en una Action.
