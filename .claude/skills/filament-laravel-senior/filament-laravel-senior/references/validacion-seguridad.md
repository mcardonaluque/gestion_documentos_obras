# Validación y seguridad

## Contenido
1. Dónde validar
2. FormRequest tipado
3. Rule personalizada
4. Validación en Filament
5. Policies
6. Checklist de seguridad

## 1. Dónde validar

| Contexto | Herramienta |
|---|---|
| Endpoint HTTP / API | `FormRequest` |
| Formularios Filament | Reglas del componente + Rule objects |
| Reglas reutilizables | `Rule` personalizada (invokable) |
| Datos ya validados | DTO tipado (sin volver a validar) |

## 2. FormRequest tipado

```php
<?php

declare(strict_types=1);

namespace App\Http\Requests;

use App\DTOs\CreateOrderData;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Valida la creación de un pedido.
 */
final class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('create', Order::class) ?? false;
    }

    /**
     * @return array<string, list<string|\Illuminate\Contracts\Validation\ValidationRule>>
     */
    public function rules(): array
    {
        return [
            'customer_id' => ['required', 'integer', 'exists:customers,id'],
            'product_ids' => ['required', 'array', 'min:1'],
            'product_ids.*' => ['integer', 'exists:products,id'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    public function toData(): CreateOrderData
    {
        /** @var array{customer_id: int, product_ids: list<int>, notes?: string|null} $validated */
        $validated = $this->validated();

        return CreateOrderData::fromArray($validated);
    }
}
```

El `@var` sobre `validated()` es la forma aceptada de dar tipo a lo que PHPStan ve como `mixed`.

## 3. Rule personalizada

```php
<?php

declare(strict_types=1);

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * El pedido no puede superar el límite de importe del cliente.
 */
final readonly class WithinCreditLimit implements ValidationRule
{
    public function __construct(private int $limitCents) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_numeric($value) && (int) $value > $this->limitCents) {
            $fail('El importe supera el límite de crédito.');
        }
    }
}
```

## 4. Validación en Filament

```php
TextInput::make('total')
    ->numeric()
    ->required()
    ->rules([new WithinCreditLimit($limit)]);
```

- Prefiere `->required()`, `->maxLength()`, `->unique(ignoreRecord: true)` nativos antes que reglas a mano.
- Reglas con lógica → Rule object, no closure.

## 5. Policies

```php
<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Order;
use App\Models\User;

/**
 * Autorización de acceso a pedidos.
 */
final class OrderPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->can('orders.view');
    }

    public function update(User $user, Order $order): bool
    {
        return $user->can('orders.update') && $order->customer->team_id === $user->team_id;
    }
}
```

- Filament usa automáticamente las Policies registradas para el modelo del Resource.
- Para acciones personalizadas, añade un método a la Policy y usa `->authorize('approve')` en la `Action`.
- Controla también el acceso a nivel de consulta (`getEloquentQuery()`) cuando haya multitenencia o datos por equipo; la Policy no filtra listados por sí sola.

## 6. Checklist de seguridad

- [ ] Todo input externo pasa por FormRequest o reglas del componente
- [ ] Cada acción sensible tiene Policy/`authorize`
- [ ] Listados filtrados por propietario/equipo cuando aplica
- [ ] Mass assignment controlado (`$fillable` explícito, sin `$guarded = []`)
- [ ] Sin datos sensibles en logs ni en mensajes de error
