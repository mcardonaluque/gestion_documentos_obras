# Testing en Laravel + Filament

Usa Pest o PHPUnit según el proyecto (respeta el que ya exista). Los ejemplos usan Pest. Aplica también PHPStan a `tests/` con un nivel razonable.

## Contenido
1. Principios
2. Tests de Actions y Services
3. Tests de Resources de Filament
4. Tests de Policies
5. Tests de validación
6. Base de datos de test

## 1. Principios

- Una Action o Service se testea sin UI; la UI solo necesita pruebas de integración básicas.
- Un test por comportamiento, con nombres descriptivos.
- Factories para los datos; evita fixtures manuales.
- Modo estricto de Eloquent activo en tests para detectar N+1.
- Prueba el caso feliz, el rechazo por autorización y los errores de validación.

## 2. Actions y Services

```php
it('crea un pedido con sus productos', function (): void {
    $customer = Customer::factory()->create();
    $products = Product::factory()->count(2)->create();

    $order = app(CreateOrder::class)->execute(
        new CreateOrderData($customer->id, $products->pluck('id')->all()),
    );

    expect($order->products)->toHaveCount(2);
});
```

## 3. Resources de Filament

Los componentes de Filament son Livewire; se prueban con `livewire()`:

```php
use function Pest\Livewire\livewire;

beforeEach(function (): void {
    $this->actingAs(User::factory()->admin()->create());
});

it('lista pedidos', function (): void {
    $orders = Order::factory()->count(3)->create();

    livewire(ListOrders::class)
        ->assertCanSeeTableRecords($orders);
});

it('busca por cliente', function (): void {
    $order = Order::factory()->create();

    livewire(ListOrders::class)
        ->searchTable($order->customer->name)
        ->assertCanSeeTableRecords([$order]);
});

it('crea un pedido', function (): void {
    $customer = Customer::factory()->create();

    livewire(CreateOrder::class)
        ->fillForm(['customer_id' => $customer->id, 'notes' => 'Urgente'])
        ->call('create')
        ->assertHasNoFormErrors();

    expect(Order::query()->count())->toBe(1);
});

it('exige el cliente', function (): void {
    livewire(CreateOrder::class)
        ->fillForm(['customer_id' => null])
        ->call('create')
        ->assertHasFormErrors(['customer_id' => 'required']);
});
```

Acciones de tabla: usa `TestAction` (`Filament\Actions\Testing\TestAction`) con `->table($record)` y `callAction`. Confirma la sintaxis exacta en la documentación de testing de tu versión.

## 4. Policies

```php
it('impide a un usuario sin permiso editar pedidos', function (): void {
    $user = User::factory()->create();
    $order = Order::factory()->create();

    expect($user->can('update', $order))->toBeFalse();
});
```

Prueba también que un usuario de otro equipo no ve los registros en el listado.

## 5. Validación

Cubre cada regla de los FormRequest y Rules personalizadas con casos válidos e inválidos (`dataset` de Pest ayuda a no repetir).

## 6. Base de datos de test

- Usa una base de datos dedicada a tests, nunca la de desarrollo.
- `RefreshDatabase` o `DatabaseTransactions` según la velocidad necesaria.
- Si la base es SQL Server, asegúrate de que el entorno de CI tenga el driver `sqlsrv` y una instancia accesible; replica collation y nivel de compatibilidad de producción.
- Ejecuta tests + PHPStan + Pint en CI en cada PR.
