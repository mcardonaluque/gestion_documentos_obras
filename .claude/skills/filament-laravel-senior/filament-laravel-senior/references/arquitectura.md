# Arquitectura: capas y responsabilidades

## Contenido
1. Dónde va cada cosa
2. DTO
3. Action
4. Service
5. Repository
6. Inyección de dependencias
7. Estructura de carpetas

## 1. Dónde va cada cosa

| Capa | Responsabilidad | No debe |
|---|---|---|
| Resource / Page (Filament) | Declarar UI y delegar | Contener reglas de negocio ni consultas complejas |
| Action | Un caso de uso concreto (`CreateOrder`) | Conocer la UI |
| Service | Lógica reutilizable que coordina varias acciones/repositorios | Ser un cajón de sastre |
| Repository | Consultas complejas y acceso a datos | Contener reglas de negocio |
| DTO | Transportar datos tipados | Tener comportamiento relevante |
| Model | Relaciones, casts, scopes | Orquestar procesos |

Regla práctica: si dudas entre Action y Service, empieza por una Action (una clase, un método `execute`).

## 2. DTO

```php
<?php

declare(strict_types=1);

namespace App\DTOs;

/**
 * Datos necesarios para crear un pedido.
 */
final readonly class CreateOrderData
{
    /**
     * @param list<int> $productIds
     */
    public function __construct(
        public int $customerId,
        public array $productIds,
        public ?string $notes = null,
    ) {}

    /**
     * @param array{customer_id: int, product_ids: list<int>, notes?: string|null} $data
     */
    public static function fromArray(array $data): self
    {
        return new self(
            customerId: $data['customer_id'],
            productIds: $data['product_ids'],
            notes: $data['notes'] ?? null,
        );
    }
}
```

## 3. Action

```php
<?php

declare(strict_types=1);

namespace App\Actions\Orders;

use App\DTOs\CreateOrderData;
use App\Models\Order;
use Illuminate\Database\ConnectionInterface;

/**
 * Crea un pedido y asocia sus productos en una transacción.
 */
final readonly class CreateOrder
{
    public function __construct(private ConnectionInterface $db) {}

    public function execute(CreateOrderData $data): Order
    {
        return $this->db->transaction(function () use ($data): Order {
            $order = Order::query()->create([
                'customer_id' => $data->customerId,
                'notes' => $data->notes,
            ]);

            $order->products()->attach($data->productIds);

            return $order;
        });
    }
}
```

## 4. Service

Úsalo cuando varios casos de uso comparten lógica o hay que coordinar varias acciones:

```php
final readonly class OrderService
{
    public function __construct(
        private CreateOrder $createOrder,
        private NotifyCustomer $notifyCustomer,
    ) {}

    public function place(CreateOrderData $data): Order
    {
        $order = $this->createOrder->execute($data);
        $this->notifyCustomer->execute($order);

        return $order;
    }
}
```

## 5. Repository

Solo si hay consultas complejas o reutilizadas. Define una interfaz si necesitas sustituirlo en tests.

```php
interface OrderRepository
{
    /** @return Collection<int, Order> */
    public function pendingForCustomer(int $customerId): Collection;
}
```

Enlaza en un ServiceProvider: `$this->app->bind(OrderRepository::class, EloquentOrderRepository::class);`

## 6. Inyección de dependencias

- Por constructor, tipada, con `private readonly`.
- En Filament, las acciones reciben las dependencias resolviéndolas con el contenedor dentro del método que las usa (`app(CreateOrder::class)` es aceptable **solo** en el borde de la UI, porque Filament instancia Resources/Pages sin constructor inyectable). Documenta esa excepción con un comentario breve.
- Evita `auth()`, `request()`, `config()` dentro de Services; inyecta `Guard`, `Request` o valores de config.

## 7. Estructura de carpetas

```
app/
├── Actions/<Dominio>/
├── DTOs/
├── Services/
├── Repositories/
├── Policies/
├── Http/Requests/
└── Filament/Resources/<Recurso>/
```
