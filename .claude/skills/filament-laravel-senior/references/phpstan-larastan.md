# PHPStan + Larastan (nivel alto)

## Contenido
1. Reglas generales
2. Relaciones y genéricos
3. Colecciones
4. Arrays con forma conocida
5. Modelos y propiedades
6. Errores frecuentes y su solución

## 1. Reglas generales

- Tipos nativos en todo. `declare(strict_types=1);` en clases nuevas, si encaja con las de su carpeta; no lo añadas a archivos existentes sin que se pida.
- No uses `mixed`. Si algo llega sin tipo (request, config, JSON), valídalo y conviértelo a un tipo concreto o a un DTO.
- No silencies con `@phpstan-ignore` salvo caso documentado y con motivo.
- Prefiere `readonly` en DTOs y value objects.

## 2. Relaciones y genéricos

Larastan exige genéricos en relaciones:

```php
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** @return HasMany<Order, $this> */
public function orders(): HasMany
{
    return $this->hasMany(Order::class);
}

/** @return BelongsTo<Customer, $this> */
public function customer(): BelongsTo
{
    return $this->belongsTo(Customer::class);
}
```

Para `BelongsToMany` con pivote: `@return BelongsToMany<Role, $this>`.

## 3. Colecciones

```php
use Illuminate\Database\Eloquent\Collection;

/** @return Collection<int, Order> */
public function pendingOrders(): Collection
{
    return Order::query()->where('status', OrderStatus::Pending)->get();
}
```

- Eloquent: `Illuminate\Database\Eloquent\Collection<int, Model>`.
- Genérica: `Illuminate\Support\Collection<int, string>`.

## 4. Arrays con forma conocida

```php
/**
 * @param array{name: string, email: string, role?: string} $data
 * @return array<string, scalar>
 */
```

- Listas: `list<string>`. Mapas: `array<string, int>`.
- Si el array tiene una forma estable y se reutiliza, conviértelo en DTO.

## 5. Modelos y propiedades

Declara las propiedades mágicas con `@property` (o usa el helper de Larastan si el proyecto lo tiene):

```php
/**
 * @property int $id
 * @property string $name
 * @property OrderStatus $status
 * @property-read Customer $customer
 * @property-read Collection<int, OrderLine> $lines
 */
final class Order extends Model {}
```

Los casts en `casts(): array` los infiere Larastan, pero aun así documenta con `@property` los tipos de salida cuando haya enums, fechas o value objects.

Scopes: `@param Builder<Order> $query` y `@return Builder<Order>`.

## 6. Errores frecuentes

| Error | Solución |
|---|---|
| `Method ... return type has no value type specified in iterable type array` | Añade `@return array<K, V>` |
| `Relation ... generic type ... missing` | Añade `@return HasMany<Related, $this>` |
| `Cannot access property on mixed` | Tipa la fuente (DTO, cast, `instanceof`) |
| `Call to an undefined method Builder::...` | `@param Builder<Model>` correcto o usa scope tipado |
| `Parameter #1 expects int, string given` | Convierte con un DTO/validación, no con `(int)` a ciegas |
| Acceso a `$request->input()` devuelve `mixed` | Usa `$request->validated()` y un DTO tipado |
