# Laravel 12: buenas prácticas

## Contenido
1. Modo estricto de Eloquent
2. Controladores, rutas y respuestas
3. Eloquent y modelos
4. Configuración y entorno
5. Colas, eventos y transacciones
6. Caché y rendimiento
7. Seguridad
8. Manejo de errores y logging
9. Despliegue

## 1. Modo estricto de Eloquent

Activa en `AppServiceProvider::boot()` para detectar problemas pronto:

```php
public function boot(): void
{
    // Lanza excepción ante lazy loading, atributos descartados o inexistentes.
    Model::shouldBeStrict(! $this->app->isProduction());

    // Evita comandos destructivos (migrate:fresh, db:wipe) en producción.
    DB::prohibitDestructiveCommands($this->app->isProduction());
}
```

En producción desactiva el modo estricto para que un N+1 no tumbe la aplicación, y registra el lazy loading en logs si quieres vigilarlo.

## 2. Controladores, rutas y respuestas

- Controladores delgados: validar (FormRequest) → delegar (Action/Service) → responder.
- Route model binding en lugar de `find()` manual; rutas con nombre.
- API: usa API Resources (`JsonResource`) para dar forma a la salida y no expongas modelos directamente.
- Controladores de una sola acción (`__invoke`) para casos de uso concretos.
- Respuestas con códigos HTTP correctos y formato de error consistente.

## 3. Eloquent y modelos

- `$fillable` explícito; nunca `$guarded = []`.
- Casts en `casts()`; enums respaldados para estados y tipos.
- Relaciones con genéricos PHPDoc (ver `phpstan-larastan.md`).
- Scopes con nombre para consultas repetidas; evita lógica de negocio en el modelo.
- `Model::query()` en lugar de llamadas estáticas mágicas, para que PHPStan las entienda.
- `findOrFail`/`firstOrFail` cuando la ausencia es un error; no devuelvas `null` silenciosamente.
- Evita `DB::raw` con valores interpolados; usa siempre bindings.
- Observers o eventos de modelo solo para efectos secundarios simples; lo demás, en Actions.
- Factories y seeders para todos los modelos que se testeen.

## 4. Configuración y entorno

- Lee `env()` **solo** en archivos de `config/`. En el resto del código usa `config('...')` o, mejor, inyecta el valor.
- Valores por defecto sensatos en `config/` y variables en `.env.example` documentadas.
- Con la caché de configuración activa, `env()` fuera de `config/` devuelve `null`.

## 5. Colas, eventos y transacciones

- Todo lo lento o externo (emails, exportaciones, llamadas a APIs, importaciones) va a una cola.
- Jobs **idempotentes** y con `tries`/`backoff` definidos; `ShouldBeUnique` cuando no deba duplicarse.
- Envía los jobs tras confirmar la transacción: `afterCommit()` en el job o `DB::afterCommit(...)`; si no, el job puede ejecutarse antes de que existan los datos.
- Transacciones cortas, solo en la Action que lo necesita; no mezcles llamadas externas dentro de una transacción.
- Eventos para desacoplar efectos secundarios; listeners en cola si son lentos.

## 6. Caché y rendimiento

- Cachea resultados costosos y poco cambiantes con claves explícitas y TTL; invalida al escribir.
- `Cache::remember()` para lecturas; locks (`Cache::lock`) para evitar ejecuciones concurrentes.
- Paginación en todos los listados (`paginate`/`cursorPaginate`).
- Detecta N+1 con el modo estricto en local y en tests.

## 7. Seguridad

- Validación en el borde, autorización con Policies, sin confiar en datos del cliente.
- Protección CSRF activa en rutas web; Sanctum/Passport para APIs.
- Rate limiting (`RateLimiter`, middleware `throttle`) en login y endpoints sensibles.
- No registres contraseñas, tokens ni datos personales en logs.
- Cifra datos sensibles con el cast `encrypted`.
- Mantén dependencias al día (`composer audit` en CI).

## 8. Manejo de errores y logging

- Excepciones de dominio propias (`OrderAlreadyApprovedException`) en lugar de `RuntimeException` genéricas.
- Captura solo lo que sepas tratar; no uses `catch (Throwable)` vacío.
- Logs con contexto estructurado: `Log::warning('Pedido rechazado', ['order_id' => $order->id])`.
- Usa canales de log distintos para auditoría y errores técnicos.

## 9. Despliegue

Orden típico en el script de despliegue:

```bash
composer install --no-dev --optimize-autoloader
php artisan migrate --force
php artisan optimize          # cachea configuración, rutas y vistas
php artisan filament:optimize # cachea componentes de Filament e iconos
php artisan queue:restart
```

- Activa OPcache en el servidor.
- Ejecuta migraciones con `--force` en producción y revisa antes las que alteren tablas grandes.
- Mantén `APP_DEBUG=false` y `APP_ENV=production`.
