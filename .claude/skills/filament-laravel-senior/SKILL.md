---
name: filament-laravel-senior
description: Arquitectura y calidad de código PHP en Laravel 12 - reparto en capas (Services, Actions, DTOs, Repositories), inyección de dependencias, tipado y errores de PHPStan/Larastan, FormRequests, Rules, Policies, colas, caché, manejo de errores y despliegue. Úsala cuando el usuario pida crear o refactorizar un Service, Action, DTO, Policy, FormRequest o Job, extraer lógica de negocio de un Resource o modelo, corregir tipos o errores de PHPStan, o preparar un despliegue. Para Resources, migraciones, consultas y tests usa las skills específicas del proyecto.
---

# Arquitectura y calidad en Laravel

Complementa a las demás skills del proyecto. Si algo de aquí contradice a `CLAUDE.md`, a una skill específica o a las convenciones del código existente, **prevalecen estos últimos**.

| Para... | Usa la skill |
|---|---|
| Código de Filament | `filament-v4-conventions` |
| Crear o modificar un Resource | `filament-resource` |
| Migraciones y consultas | `sqlserver-laravel` |
| Tests | `filament-pest-tests` |
| PHPDoc y comentarios | `code-documentation` |

## Flujo de trabajo

1. Lee **solo** las referencias que apliquen (tabla de abajo).
2. Mira cómo resuelven lo mismo las clases vecinas y sigue su patrón.
3. Pregunta si la decisión corresponde al usuario (reglas de negocio, esquema, paquetes, borrados). En detalles menores, asume lo razonable y dilo en el resumen.
4. Escribe el código y repasa el checklist final.

| Si la tarea toca... | Lee |
|---|---|
| Services, Actions, DTOs, Repositories, DI | `references/arquitectura.md` |
| Tipos, genéricos, errores de PHPStan/Larastan | `references/phpstan-larastan.md` |
| FormRequest, Rules, Policies, autorización | `references/validacion-seguridad.md` |
| Colas, caché, configuración, errores, despliegue | `references/laravel-buenas-practicas.md` |
| Filament: `live()`, enums, widgets, importar/exportar, rendimiento | `references/filament-buenas-practicas.md` |
| SQL Server: diseño de índices, `INCLUDE`, bloqueos, unique con soft deletes | `references/sqlserver.md` |

Los ejemplos de las referencias usan `strict_types` y `final`; aplícalos según las reglas siguientes.

## Reglas

### Tipado
- Tipos en parámetros, retornos y propiedades. Evita `mixed`.
- Genéricos en relaciones y colecciones, y shapes en arrays, cuando el tipo no se infiera.
- `declare(strict_types=1);` y `final`: en clases **nuevas**, si encajan con las de su carpeta. No los añadas a archivos existentes sin que se pida: pueden cambiar el comportamiento o romper herencias.
- El proyecto no tiene configuración de PHPStan: úsalo como guía de tipado, no como comprobación obligatoria.

### Arquitectura
- Sin lógica de negocio en Resources, Pages ni modelos: extráela a Services o Actions.
- Dependencias por constructor. `app()` solo en el borde de la UI de Filament.
- Métodos cortos y una responsabilidad por clase; early return para las guardas.
- No crees capas nuevas (Repository, DTO) si el caso no las necesita.

### Seguridad
- Toda entrada externa se valida con FormRequest, Rules o reglas del componente.
- Toda acción sensible se autoriza con Policy. La Policy no filtra listados: acota también la consulta.
- Sin datos personales, tokens ni contraseñas en logs.

### Laravel
- `env()` solo en `config/`.
- Tareas lentas o externas en cola, con jobs idempotentes y `afterCommit`.
- `$fillable` explícito y enums para estados.

## Checklist final

- [ ] Tipos completos, sin `mixed` injustificado
- [ ] Sin lógica de negocio en Resource, Page o modelo
- [ ] Dependencias inyectadas
- [ ] Validación y Policy cubiertas
- [ ] Tareas pesadas en cola; `env()` solo en `config/`
- [ ] Mismo estilo que las clases vecinas
- [ ] Código documentado, tests ejecutados o propuestos y `vendor/bin/pint --dirty`
- [ ] Suposiciones explicadas en el resumen
