---
name: filament-pest-tests
description: Cómo escribir tests con Pest y Livewire para Resources, páginas, tablas, formularios y acciones de Filament v4 en Laravel 12 con SQL Server. Úsala siempre que el usuario pida tests, pruebas, cobertura, TDD, "comprueba que funciona" o tras crear/modificar un Resource, una acción o un formulario de Filament, aunque no diga la palabra Pest.
---

# Tests de Filament v4 con Pest

## Seguridad de la base de datos (leer primero)

`RefreshDatabase` **vacía la base de datos**. Antes de ejecutar tests:
1. Comprueba en `phpunit.xml` o `.env.testing` que `DB_DATABASE` es una base **exclusiva de pruebas** (por ejemplo `miapp_testing`), nunca la de desarrollo ni producción.
2. Si no existe esa configuración, para y avisa al usuario en lugar de ejecutar.

## Reglas

- Un archivo por Resource en `tests/Feature/Filament/` (por ejemplo `ProductResourceTest.php`).
- Autentica un usuario con permisos suficientes en `beforeEach`. Si hay varios paneles, selecciona el correcto con `Filament::setCurrentPanel('admin')`.
- Usa factories. Si falta la factory del modelo, créala.
- Prueba: listado, búsqueda/filtros, crear, editar, validaciones y borrado. Si hay Policy, prueba también que un usuario sin permiso no puede acceder.
- Si el proyecto usa PHPUnit en vez de Pest, adapta la sintaxis.
- Nombres de test descriptivos (en español) que expliquen la regla de negocio que se comprueba; comenta solo las preparaciones no evidentes (skill `code-documentation`).

## Plantilla

```php
<?php

use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Product;
use App\Models\User;
use Filament\Actions\Testing\TestAction;

use function Pest\Livewire\livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

it('lista productos', function () {
    $products = Product::factory()->count(3)->create();

    livewire(ListProducts::class)
        ->assertOk()
        ->assertCanSeeTableRecords($products);
});

it('busca por nombre', function () {
    $a = Product::factory()->create(['name' => 'Alpha']);
    $b = Product::factory()->create(['name' => 'Beta']);

    livewire(ListProducts::class)
        ->searchTable('Alpha')
        ->assertCanSeeTableRecords([$a])
        ->assertCanNotSeeTableRecords([$b]);
});

it('crea un producto', function () {
    $data = Product::factory()->make();

    livewire(CreateProduct::class)
        ->fillForm([
            'name' => $data->name,
            'category_id' => $data->category_id,
            'price' => $data->price,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $this->assertDatabaseHas(Product::class, ['name' => $data->name]);
});

it('valida los campos obligatorios', function () {
    livewire(CreateProduct::class)
        ->fillForm(['name' => null])
        ->call('create')
        ->assertHasFormErrors(['name' => 'required']);
});

it('edita un producto', function () {
    $product = Product::factory()->create();

    livewire(EditProduct::class, ['record' => $product->getRouteKey()])
        ->fillForm(['name' => 'Nuevo nombre'])
        ->call('save')
        ->assertHasNoFormErrors();

    expect($product->refresh()->name)->toBe('Nuevo nombre');
});

it('borra desde la tabla', function () {
    $product = Product::factory()->create();

    livewire(ListProducts::class)
        ->callAction(TestAction::make('delete')->table($product));

    $this->assertModelMissing($product);
});
```

Si un método de testing no existe o falla, busca la API vigente en la documentación de Filament (herramienta de docs de Laravel Boost) antes de inventarla.

## Ejecutar

```bash
php artisan test --compact --filter=ProductResourceTest
```
Cuando pasen, ejecuta también `vendor/bin/pint --dirty`.
