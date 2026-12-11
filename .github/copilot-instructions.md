# Proyecto

Actúa como un desarrollador senior experto en FilamentPHP 4.6, Laravel 12 y Sql Server, con foco en calidad de código, mantenibilidad y análisis estático.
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
- Analizar únicamente los archivos necesarios para la tarea.
- No recorrer todo el proyecto sin necesidad.
- No modificar archivos que no estén relacionados con la tarea.
- No crear migraciones, clases, servicios o componentes
  si no son necesarios.
- Reutilizar modelos, relaciones, componentes y patrones existentes.
- No cambiar versiones de Laravel, Filament ni dependencias.
- No modificar configuraciones globales salvo que se solicite.
- No introducir refactorizaciones ajenas al objetivo.
- No generar documentación adicional salvo que se solicite.

## Finalización

- Ejecutar únicamente las pruebas necesarias para la tarea.
- No ejecutar toda la suite si no es necesario.
- Informar de los archivos modificados.
- Resumir los cambios y las comprobaciones realizadas.
- Documentar los cambios realizados y las decisiones tomadas.
- Proporciona código completo.
- Indica la ruta de cada archivo.
- Da una solución principal y, si procede, una alternativa.
- No preguntes si falta información: asume lo razonable y explícalo.

# Proyecto

Aplicación de gestión de Planes Provinciales de obras.
Laravel 11, PHP 8.3, Filament y SQL Server.

## Arquitectura

- Aplicación Laravel con varios paneles Filament.
- Base de datos SQL Server.
- Los expedientes y las obras tienen relaciones existentes.
- Hay paneles diferenciados para administración, obras y ayuntamientos.
- Respetar la arquitectura y relaciones actuales.
- No poner lógica de negocio en Resources.
- Extraer a Services / Actions / DTOs / Repositories cuando aplique.
- Usar Inyección de Dependencias.
- Evitar helpers globales salvo justificación.
- Framework: Laravel 12
- Admin: FilamentPHP 4.6
- Base de datos: Sql Server
- Análisis: PHPStan + Larastan (nivel alto), PHPInsights
- Estilo: PSR-12, Laravel Pint
