# Kit de IA para Laravel 12 + Filament v4 + SQL Server

## Contenido

| Skill | Para qué |
|---|---|
| `filament-v4-conventions` | Evita errores de la v3: namespaces, estructura, tablas, acciones |
| `filament-resource` | Flujo para crear/modificar un CRUD de Filament (incluye esqueleto de referencia) |
| `sqlserver-laravel` | Migraciones y consultas seguras para SQL Server + reglas antes de tocar la BD |
| `filament-pest-tests` | Tests con Pest + Livewire para Resources, con protección de la BD |
| `laravel-code-review` | Revisión de diffs/PR por severidad |
| `feature-workflow` | Explorar, planificar, implementar y verificar una funcionalidad |
| `code-documentation` | Estándar de documentación (PHPDoc, migraciones, Resources, docs de módulo) que el resto de skills exige |

## Instalación

1. Copia `.claude/skills/` a la raíz de tu proyecto (donde está `composer.json`).
2. Copia `CLAUDE.md` a la raíz y `.github/copilot-instructions.md` a `.github/`.
   Si ya existen (por ejemplo, generados por Laravel Boost), **fusiona el contenido** en vez de sobrescribir.
3. Instala Laravel Boost (MCP): `composer require laravel/boost --dev` y `php artisan boost:install`.
4. Abre el proyecto en VS Code y comprueba que las skills aparecen:
   - Claude Code: escribe `/` en el chat o ejecuta `/skills`.
   - Copilot: abre "Chat: Open Customizations" (paleta de comandos) y revisa la pestaña de skills.
   Si Copilot no las lista desde `.claude/skills/`, copia la carpeta a `.github/skills/`.
5. Prueba con una petición real: "Crea un Resource para la tabla X".

## Mantenimiento

- Pon en `description` las frases con las que sueles pedir las cosas: eso decide cuándo se activa cada skill.
- Cuando el agente repita un error, añade una regla corta a la skill correspondiente.
- Tras actualizar Filament o Laravel, revisa las skills por si cambió alguna API.
