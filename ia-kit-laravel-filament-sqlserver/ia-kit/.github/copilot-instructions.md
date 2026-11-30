# Proyecto

Aplicación Laravel 12.71 con panel de administración Filament v4.15, base de datos SQL Server (driver `sqlsrv`), editor VS Code.

## Comandos habituales

- Tests: `php artisan test --compact` (BD de pruebas separada; ver skill `filament-pest-tests`)
- Estilo: `vendor/bin/pint --dirty`
- Crear Resource: `php artisan make:filament-resource Nombre --generate --no-interaction`

## Reglas

- Filament es **v4**: no uses APIs de la v3 (ver skill `filament-v4-conventions`).
- La BD es **SQL Server**: no uses sintaxis MySQL (ver skill `sqlserver-laravel`).
- Nunca ejecutes `migrate:fresh`, `db:wipe` ni borrados masivos sin confirmación.
- No leas ni muestres `.env`. No instales paquetes sin preguntar.
- Sigue las convenciones del código existente antes de proponer otras.
- **Documenta siempre el código** que escribas o modifiques (skill `code-documentation`).
- Responde en español. Documentación y comentarios en español; identificadores (clases, métodos, variables) como ya esté en el proyecto.
