---
name: filament-laravel-senior
description: Escribe, refactoriza y revisa código para FilamentPHP 4.x y Laravel 12 con SQL Server, cumpliendo PHPStan/Larastan de nivel alto, PHPInsights, PSR-12 y Laravel Pint. Usar siempre que el usuario pida crear o modificar Resources, formularios, tablas, infolists, acciones, páginas, widgets, modelos, relaciones, Services, Actions, DTOs, Policies, FormRequests o migraciones en un proyecto Filament/Laravel, o cuando pida corregir errores de PHPStan/Larastan, mejorar la puntuación de PHPInsights, aplicar buenas prácticas, escribir tests, optimizar rendimiento o preparar el despliegue, o revisar la calidad de código PHP, aunque no mencione estas herramientas.
---

# Desarrollo Filament + Laravel: calidad y mantenibilidad

Stack: Laravel 12, Filament 4.x, SQL Server (driver `sqlsrv`). Herramientas: PHPStan + Larastan (nivel alto), PHPInsights, Laravel Pint (PSR-12).

## Flujo de trabajo

1. Identifica qué se pide y lee **solo** las referencias que apliquen (tabla de abajo).
2. Si falta información, no preguntes: asume lo razonable y declara las suposiciones al inicio de la respuesta.
3. Escribe el código siguiendo las reglas de este archivo.
4. Antes de responder, repasa el checklist final.

| Si la tarea toca... | Lee |
|---|---|
| Tipos, genéricos, PHPDoc, errores de PHPStan/Larastan | `references/phpstan-larastan.md` |
| Estructura de capas: Services, Actions, DTOs, Repositories, DI | `references/arquitectura.md` |
| Resources, formularios, tablas, infolists, acciones, páginas | `references/filament-resources.md` |
| FormRequest, Rules, Policies, autorización | `references/validacion-seguridad.md` |
| Migraciones, índices, casts, consultas, rendimiento (SQL Server) | `references/sqlserver.md` |
| Buenas prácticas generales de Laravel (colas, caché, config, errores, despliegue) | `references/laravel-buenas-practicas.md` |
| Buenas prácticas de Filament (acceso, formularios, tablas, widgets, patrones obsoletos) | `references/filament-buenas-practicas.md` |
| Escribir o revisar tests (Actions, Resources, Policies, validación) | `references/testing.md` |

## Reglas obligatorias

### Tipado y análisis estático
- El código debe pasar PHPStan/Larastan sin errores. Evita `mixed`.
- `declare(strict_types=1);` en todos los archivos. Tipos en parámetros, retornos y propiedades.
- PHPDoc donde el tipo no se infiere: genéricos en colecciones y relaciones, shapes en arrays. Usa `@param`, `@return` y `@var` solo cuando aporten.
- Tipa correctamente Models, DTOs y Services.

### Calidad (PHPInsights)
- Métodos cortos, baja complejidad ciclomática, una responsabilidad por clase (SRP).
- Evita múltiples `return` innecesarios: prefiere un flujo con early return solo para guardas; si no, un único retorno.
- Clases `final` por defecto cuando no estén pensadas para heredarse.

### Arquitectura
- Sin lógica de negocio en Resources, Pages ni Models gordos: extrae a Services, Actions, DTOs o Repositories.
- Inyección de dependencias por constructor. Evita helpers globales (`auth()`, `app()`, `request()`) salvo justificación explícita.

### Filament
- Usa los patrones nativos: Forms, Tables, Infolists, Actions.
- Reutiliza schemas en clases separadas; evita closures complejas dentro del Resource.
- Eager loading para evitar N+1.

### Validación y seguridad
- FormRequest o Rules personalizadas, con validación tipada y documentada.
- Autorización con Policies; no dejes acciones sin `authorize`/policy.

### Base de datos (SQL Server)
- Propón índices cuando aplique. Usa casts en los modelos.
- Evita consultas ineficientes (selects de más, consultas en bucles, `LIKE '%x'`).

### Documentación del código
- PHPDoc claro en clases y métodos públicos (qué hace, parámetros, retorno, excepciones).
- Explica brevemente las decisiones importantes.
- Comentarios en línea solo cuando aporten valor; no narres lo que el código ya dice.

## Buenas prácticas clave

Resumen; el detalle está en `laravel-buenas-practicas.md` y `filament-buenas-practicas.md`.

**Laravel**
- Activa `Model::shouldBeStrict()` fuera de producción para detectar N+1 y atributos inexistentes.
- `env()` solo en `config/`; en el resto, `config()` o valores inyectados.
- Tareas lentas o externas a cola, con jobs idempotentes y `afterCommit`.
- Controladores delgados: FormRequest → Action/Service → respuesta (API Resources en APIs).
- `$fillable` explícito, enums para estados y excepciones de dominio propias.

**Filament**
- El usuario implementa `FilamentUser` (`canAccessPanel`) o nadie entrará en producción.
- `live(onBlur: true)` en lugar de `live()` indiscriminado; sin lógica de negocio en hooks.
- `searchable()`/`sortable()` solo en columnas indexadas; sin consultas dentro de `state()`.
- Acciones con `authorize()` y confirmación si son destructivas, delegando en Actions de dominio.
- Usa los namespaces actuales de Filament 4 (ver tabla de obsoletos en `filament-buenas-practicas.md`).
- Despliegue con `filament:optimize` y `optimize`.

**Tests**
- Actions y Services con tests unitarios; Resources con `livewire()`; Policies y validación cubiertas.

## Formato de respuesta

- Código **completo** (no fragmentos con `...`), cada archivo con su ruta como encabezado, por ejemplo `app/Filament/Resources/Users/UserResource.php`.
- Una **solución principal** y, si procede, una **alternativa** con sus compromisos.
- Resumen breve de las decisiones y de las suposiciones hechas.
- Si propones índices o cambios de esquema, incluye la migración.

## Checklist final

- [ ] `strict_types`, tipos en todo, sin `mixed` injustificado
- [ ] PHPDoc con genéricos en relaciones, colecciones y arrays
- [ ] Ninguna lógica de negocio en Resource/Page
- [ ] Dependencias inyectadas, sin helpers globales
- [ ] Eager loading en tablas y listados
- [ ] Validación + Policy cubiertas
- [ ] Casts e índices considerados
- [ ] Métodos cortos y complejidad baja
- [ ] Sin patrones obsoletos de Filament; acciones con `authorize()`
- [ ] Tareas pesadas en cola; `env()` solo en `config/`
- [ ] Tests propuestos para Actions, Policies y validación
- [ ] Rutas de archivo indicadas y suposiciones explicadas
