# Filament 4.x: buenas prácticas

Estas prácticas complementan las skills `filament-v4-conventions` y `filament-resource`. Verifica siempre contra la documentación de la versión instalada (`filamentphp.com/docs/4.x`); no mezcles patrones de otras versiones mayores.

## Contenido
1. Acceso al panel y autorización
2. Organización y nomenclatura
3. Enums con interfaces de Filament
4. Formularios
5. Tablas
6. Acciones y notificaciones
7. Widgets y dashboards
8. Tareas pesadas: importar, exportar, acciones masivas
9. Localización
10. Despliegue
11. Patrones obsoletos a evitar

## 1. Acceso al panel y autorización

- En producción, el modelo de usuario **debe** implementar `FilamentUser`; si no, nadie podrá entrar al panel.

```php
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;

final class User extends Authenticatable implements FilamentUser
{
    public function canAccessPanel(Panel $panel): bool
    {
        return $this->hasVerifiedEmail() && $this->can('panel.access');
    }
}
```

- Registra una Policy por modelo; Filament las aplica a Resources y acciones.
- Para roles y permisos granulares valora un paquete mantenido (por ejemplo, Filament Shield) en lugar de reinventarlo.
- Filtra también la consulta del Resource (`getEloquentQuery()`) cuando los datos pertenezcan a un equipo o tenant: la Policy no filtra listados.

## 2. Organización y nomenclatura

- Un Resource por modelo, en su carpeta (`Resources/Orders/`) con `Schemas/`, `Tables/` y `Pages/`.
- Grupos de navegación e iconos definidos en el Resource (`$navigationGroup`, `$navigationIcon`), idealmente con enums.
- Un Resource nunca contiene lógica de negocio: delega en Actions (ver `arquitectura.md`).
- Relation Managers para relaciones 1:N y N:M; reutilizan los mismos schemas y tablas.
- Nombres coherentes: `OrderForm`, `OrderInfolist`, `OrdersTable`, `ApproveOrderAction`.

## 3. Enums con interfaces de Filament

Un enum puede aportar etiqueta, color e icono a selects, badges e infolists, evitando duplicar mapas:

```php
use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

enum OrderStatus: string implements HasColor, HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Pendiente',
            self::Approved => 'Aprobado',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
        };
    }
}
```

Con el cast del modelo, `Select::make('status')->options(OrderStatus::class)` y `TextColumn::make('status')->badge()` funcionan sin más código.

## 4. Formularios

- Evita `->live()` en todo. Para textos usa `->live(onBlur: true)` o `->live(debounce: 500)`; cada actualización en vivo es una petición al servidor.
- Las reglas dependientes entre campos se resuelven con `Get`/`Set`, importados de `Filament\Schemas\Components\Utilities\Get` y `...\Set`.
- `afterStateUpdated` debe ser corto y delegar en un método o clase; sin lógica de negocio.
- `Select::relationship()`:
  - Catálogos pequeños: `->searchable()->preload()`.
  - Tablas grandes: solo `->searchable()` con búsqueda en servidor (`getSearchResultsUsing`) y límite de resultados.
- Usa `->default()`, `->required()`, `->maxLength()`, `->unique(ignoreRecord: true)` nativos antes que reglas manuales.
- Para campos repetidos (`Repeater`) limita el número de filas y evita consultas dentro de cada ítem.
- Datos de subida: valida tipo y tamaño (`->acceptedFileTypes()`, `->maxSize()`), usa discos privados para documentos sensibles.

## 5. Tablas

- Paginación activada (opciones razonables: 10, 25, 50). Evita `paginated(false)` en tablas grandes.
- `->searchable()` y `->sortable()` solo en columnas **indexadas** (ver `sqlserver.md`).
- Eager loading en `getEloquentQuery()` o `modifyQueryUsing`; para contadores y sumas, `->counts('relacion')` / `->sum('relacion', 'campo')` en lugar de calcularlos por fila.
- Evita consultas dentro de `->state()` o `->formatStateUsing()`.
- `->toggleable()` para columnas secundarias; `->deferLoading()` en tablas pesadas para cargar tras el render inicial.
- Filtros con `SelectFilter`/`TernaryFilter` sobre columnas indexadas; `->persistFiltersInSession()` si mejora la usabilidad.
- Orden por defecto (`->defaultSort()`) siempre determinista.

## 6. Acciones y notificaciones

- Importa `Filament\Actions\Action` (las acciones están unificadas; los namespaces antiguos de Forms, Tables o Notifications están obsoletos).
- Toda acción sensible: `->authorize()` o `->visible()`/`->hidden()` con Policy, y `->requiresConfirmation()` si es destructiva.
- La acción recoge datos y delega en una Action de dominio; no lleva la lógica dentro.
- Feedback con `Notification::make()->success()->title(...)->send()`; usa `->successNotificationTitle()` en acciones nativas.
- Para modales con campos, usa `->schema([...])` en la acción.
- Las acciones de grupo (`BulkActionGroup`) agrupan solo acciones masivas; no metas acciones normales dentro.

## 7. Widgets y dashboards

- Agregaciones en la base de datos (`sum`, `count`, `groupBy`), no cargando colecciones completas.
- Carga diferida de widgets pesados (`$isLazy`) y sin polling si no es necesario (`$pollingInterval = null`).
- Cachea cifras costosas con TTL corto.
- Limita el rango de fechas por defecto para no escanear tablas enteras.

## 8. Tareas pesadas

- Importaciones y exportaciones con los Importers/Exporters de Filament, que se ejecutan en cola.
- Acciones masivas sobre muchos registros: despacha un job por lote (`chunk`) en lugar de procesar en la petición.
- Configura el worker de colas y supervísalo en producción.

## 9. Localización

- Etiquetas y textos en archivos `lang/` o con `->label(__('...'))`; evita cadenas fijas repartidas.
- Define `getModelLabel()`/`getPluralModelLabel()` en el Resource.
- Fechas y números con el locale de la aplicación.

## 10. Despliegue

- `php artisan filament:optimize` en cada despliegue (cachea componentes e iconos). Equivale a `filament:cache-components` + `icons:cache`; se limpia con `filament:optimize-clear`.
- `php artisan optimize` para configuración y rutas de Laravel.
- Mantén `filament:upgrade` en `post-autoload-dump` de `composer.json` (lo añade la instalación).
- OPcache activo en el servidor.

## 11. Patrones obsoletos a evitar

| Obsoleto | Usar |
|---|---|
| `Filament\Forms\Get` / `Filament\Forms\Set` | `Filament\Schemas\Components\Utilities\Get` / `Set` |
| `->form([...])` en Actions | `->schema([...])` |
| `Filament\Notifications\Actions\Action` | `Filament\Actions\Action` |
| `->actions()` / `->bulkActions()` en tablas | `->recordActions()` / `->toolbarActions()` |
| Layouts de Forms (`Section`, `Grid`...) en `Filament\Forms\Components` | `Filament\Schemas\Components` |
| Iconos como cadenas sueltas repetidas | Enums o constantes reutilizables |

Para detectar patrones obsoletos de forma automática se puede valorar una herramienta de análisis estático específica de Filament (por ejemplo, `laraveldaily/filacheck`) en CI.
