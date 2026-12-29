# SQL Server: migraciones, índices, casts y consultas

Driver de Laravel: `sqlsrv` (extensiones `pdo_sqlsrv` y `sqlsrv`). Comprueba la versión de SQL Server y el nivel de compatibilidad antes de depender de funciones recientes.

## Contenido
1. Migraciones
2. Índices
3. Casts en modelos
4. Consultas eficientes
5. Particularidades de SQL Server
6. Cómo proponer cambios

## 1. Migraciones

```php
<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('orders', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->default('pending');
            $table->unsignedInteger('total_cents')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['customer_id', 'status']);
            $table->index('created_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('orders');
    }
};
```

- `id()` crea `bigint IDENTITY` con clave primaria clustered.
- `string` → `nvarchar(255)`, `text` → `nvarchar(max)`, `boolean` → `bit`, `timestamps` → `datetime2`.
- Importes en céntimos (`unsignedInteger`/`bigInteger`) o `decimal(12, 2)`; nunca `float`.
- Claves foráneas con `onDelete` consciente (ver el punto de cascadas múltiples en la sección 5).
- Evita `->after()`: SQL Server no permite elegir la posición de una columna.

## 2. Índices

Propón un índice cuando una columna se use en:
- `WHERE` frecuente, `ORDER BY` o `JOIN`.
- Columnas `->sortable()` o `->searchable()` de tablas Filament con muchos registros.
- Filtros de tabla (`SelectFilter`, `TernaryFilter`).

Reglas:
- **Compuestos**: igualdad primero, rango/ordenación después (`['customer_id', 'status', 'created_at']`).
- Un índice `(a, b)` ya cubre las búsquedas por `a`; no añadas otro solo en `a`.
- No indexes columnas de baja cardinalidad solas (`bit`, estados con 2-3 valores).
- Límite de clave: 900 bytes en clustered y 1700 en nonclustered. Cuidado con `nvarchar` largos en índices (2 bytes por carácter).
- La PK es clustered por defecto; una PK `bigint IDENTITY` creciente es buena clave de clustering.

### Unique con nulos y soft deletes

En SQL Server un índice `UNIQUE` admite **un único NULL**, y con `softDeletes` un registro borrado seguiría bloqueando el valor. Solución: índice único **filtrado** con SQL crudo, porque el Blueprint no lo soporta.

```php
DB::statement(
    'CREATE UNIQUE NONCLUSTERED INDEX users_email_unique
     ON users (email)
     WHERE deleted_at IS NULL'
);
```

### Columnas incluidas (covering index)

Para evitar lookups en listados, usa `INCLUDE` (también con SQL crudo):

```php
DB::statement(
    'CREATE NONCLUSTERED INDEX orders_customer_status_idx
     ON orders (customer_id, status)
     INCLUDE (total_cents, created_at)'
);
```

Documenta en la migración por qué se usa SQL crudo y asegúrate de que `down()` elimine el índice.

### Búsqueda de texto

- Evita `LIKE '%texto%'` en tablas grandes (no usa el índice).
- Para búsqueda real, usa Full-Text Search (requiere catálogo e índice full-text creados con SQL crudo) o un buscador externo.

## 3. Casts en modelos

Laravel 12 usa el método `casts()`:

```php
/**
 * @return array<string, string>
 */
protected function casts(): array
{
    return [
        'status' => OrderStatus::class,
        'total_cents' => 'integer',
        'metadata' => 'array',
        'approved_at' => 'immutable_datetime',
    ];
}
```

- Enums respaldados (`string`) para estados; evita strings sueltos.
- `immutable_datetime` para fechas.
- JSON: Laravel guarda `json` como `nvarchar(max)` (según versión de SQL Server puede haber tipo `json` nativo). Para filtrar por una clave usa `JSON_VALUE`, y si es frecuente, saca el dato a una columna normal o calculada indexable.

## 4. Consultas eficientes

- Selecciona solo lo necesario: `->select([...])` en listados grandes.
- Evita N+1: `with()`, `withCount()`, `withSum()`.
- Paginación: SQL Server pagina con `OFFSET ... FETCH`, que **exige `ORDER BY`**. Ordena siempre por una columna determinista (con desempate por `id`).
- Procesos masivos: `chunkById()` o `lazyById()`, no `get()` de todo.
- Límite de **2100 parámetros** por consulta: no pases `whereIn` con miles de valores ni inserciones masivas enormes; divide en lotes (`array_chunk`) o usa una tabla temporal.
- Existencia: `exists()` en lugar de `count() > 0`.
- Actualizaciones masivas con `update()` sobre la consulta, no en bucle.
- Mueve consultas reutilizables a scopes tipados o a un Repository.

```php
/**
 * @param Builder<Order> $query
 * @return Builder<Order>
 */
public function scopePending(Builder $query): Builder
{
    return $query->where('status', OrderStatus::Pending);
}
```

## 5. Particularidades de SQL Server

- **Cascadas múltiples**: SQL Server rechaza FKs con `ON DELETE CASCADE` que formen varias rutas o ciclos. Usa `restrictOnDelete()`/`noActionOnDelete()` y borra desde la Action de dominio.
- **Collation**: por defecto es insensible a mayúsculas y acentos (`..._CI_AS`). Comparaciones, `unique` y `LIKE` no distinguen mayúsculas; no necesitas `ilike`. Mantén la collation consistente entre tablas para evitar errores en joins.
- **Aislamiento y bloqueos**: con `READ COMMITTED` las lecturas pueden bloquearse con escrituras. Valora `READ_COMMITTED_SNAPSHOT` a nivel de BD (decisión del DBA) y mantén las transacciones cortas.
- **Modificar columnas con default**: hay que eliminar antes la restricción `DEFAULT` (constraint con nombre). Si Laravel falla al cambiar una columna, revisa esto.
- **Identity**: no insertes valores en columnas `IDENTITY` sin `SET IDENTITY_INSERT`.
- **UUID**: `uniqueidentifier`; si lo usas como clave clustered, hay fragmentación con valores aleatorios (valora `NEWSEQUENTIALID()` o UUID ordenados).
- **Mayúsculas en nombres**: los identificadores van entre corchetes; evita palabras reservadas como nombres de columna.

## 6. Cómo proponer cambios

Cuando recomiendes un índice o cambio de esquema, entrega:
1. La migración completa con su ruta (`database/migrations/AAAA_MM_DD_HHMMSS_...php`).
2. La consulta o pantalla que lo justifica.
3. El coste: escrituras más lentas y espacio extra.
4. Cómo validarlo: plan de ejecución real y `SET STATISTICS IO ON`, y revisar el Query Store o las DMV de índices que faltan.
