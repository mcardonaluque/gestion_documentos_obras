---
name: sqlserver-laravel
description: Reglas para migraciones, Eloquent, Query Builder y SQL crudo contra SQL Server (driver sqlsrv) en Laravel 12. Úsala siempre que se creen o modifiquen migraciones, seeders, factories, índices, claves foráneas, consultas con groupBy, selectRaw o DB::raw, paginación, widgets con estadísticas, o cuando aparezca un error de SQL Server (SQLSTATE, "multiple cascade paths", "too many parameters", "GROUP BY", ODBC, certificate). También cuando el usuario mencione "base de datos", "migración" o "consulta lenta".
---

# SQL Server con Laravel 12

Tu instinto por defecto es MySQL/PostgreSQL. En este proyecto la BD es **SQL Server (T-SQL)**: revisa cada migración y consulta con estas reglas.

## Seguridad antes de ejecutar nada

Antes de `migrate`, `migrate:fresh`, `migrate:rollback`, `db:seed` o `db:wipe`:
1. Ejecuta `php artisan db:show` y confirma a qué servidor/base de datos apunta.
2. Si no es claramente un entorno local o de desarrollo, **para y pide confirmación**.
3. `migrate:fresh` y `db:wipe` destruyen datos: nunca sin confirmación explícita del usuario.
4. No leas ni muestres el contenido de `.env`.

## Migraciones

- **Cascadas**: SQL Server rechaza FKs con `cascadeOnDelete()` si crean varios caminos de cascada ("may cause cycles or multiple cascade paths"). Usa `noActionOnDelete()` o `restrictOnDelete()` y gestiona el borrado en el modelo, o deja una sola cascada.
- **Unique con nulos**: un índice único en SQL Server solo admite **un** NULL. Para columnas `nullable()->unique()` crea un índice filtrado:
  ```php
  DB::statement('CREATE UNIQUE INDEX uq_users_doc ON users (document) WHERE document IS NOT NULL');
  ```
- **Tipos**: `string()` es `nvarchar(255)`; `text()`, `json()` y `longText()` son `nvarchar(max)`. No indexes ni busques con LIKE sobre `nvarchar(max)`. Las consultas JSON (`whereJsonContains`) son lentas: evítalas en tablas grandes.
- **Dinero**: `decimal('price', 12, 2)`, nunca `float`.
- **Timestamps**: Laravel usa `datetime2`; no los cambies a `datetime`.
- **Seeders con ID explícito** en columnas identity fallan salvo con `SET IDENTITY_INSERT tabla ON/OFF`. Mejor deja que la BD genere el ID.
- Cada migración debe ser reversible (`down()` correcto).
- Documenta en la migración el propósito de la tabla y el **porqué** de cualquier decisión específica de SQL Server (índice filtrado, FK sin cascada...), según la skill `code-documentation`.

## Consultas

- **ORDER BY obligatorio al paginar**: siempre ordena de forma determinista (`orderBy('id')`, `latest('id')`) antes de `paginate()`/`offset()`.
- **GROUP BY estricto**: toda columna del SELECT que no sea agregada debe estar en el GROUP BY. Es un fallo habitual en widgets de Filament y reportes.
- **Límite de 2100 parámetros por consulta**: divide `whereIn` grandes y `insert` masivos con `chunk()`/`array_chunk()`.
- **Sin sintaxis MySQL** en SQL crudo:

| MySQL / Postgres | T-SQL (SQL Server) |
|---|---|
| `LIMIT n` | `TOP n` / `OFFSET .. FETCH` (usa Eloquent) |
| `NOW()` | `GETDATE()` / `SYSUTCDATETIME()` |
| `IFNULL(a, b)` | `ISNULL(a, b)` / `COALESCE` |
| `GROUP_CONCAT` | `STRING_AGG` |
| `a \|\| b` | `CONCAT(a, b)` |
| `DATE_FORMAT` | `FORMAT()` / `DATEPART()` |
| `ILIKE` | `LIKE` (la collation por defecto ya ignora mayúsculas) |

- **Collation**: la comparación de texto suele ser *case-insensitive*; no asumas distinción de mayúsculas en unique ni en filtros.
- Prefiere Eloquent/Query Builder a SQL crudo; si usas `DB::raw`, nunca interpoles variables: usa bindings.
- Revisa N+1 con `with()`/`withCount()` y evita consultas dentro de bucles.

## Errores frecuentes de conexión (ODBC)

- Falta la extensión `pdo_sqlsrv`/`sqlsrv` o el *ODBC Driver 17/18 for SQL Server*.
- Con ODBC 18 el cifrado va activado por defecto: en desarrollo local revisa `encrypt` y `trust_server_certificate` en `config/database.php` (conexión `sqlsrv`). No relajes el certificado en producción.
