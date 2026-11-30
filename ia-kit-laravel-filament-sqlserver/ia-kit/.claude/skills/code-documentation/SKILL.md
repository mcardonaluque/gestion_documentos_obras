---
name: code-documentation
description: Estándar de documentación del código del proyecto (PHPDoc en español, comentarios del porqué, documentación de migraciones, Resources de Filament, Policies, Actions, tests y docs de módulo). Úsala SIEMPRE que escribas, modifiques o refactorices cualquier código PHP, migración, Resource, Policy, Action, Service, test o configuración, y cuando el usuario pida documentar, comentar o explicar código. Toda tarea de desarrollo debe terminar con el código nuevo o modificado documentado, aunque el usuario no lo pida de forma explícita.
---

# Documentación del código

Regla del proyecto: **todo código nuevo o modificado se entrega documentado**. Documenta mientras escribes, no al final. Idioma: español, salvo que el código existente use otro; si el proyecto ya sigue una convención (ide-helper, Larastan), respétala.

## Qué documentar

| Elemento | Qué debe decir su documentación |
|---|---|
| Clases (Model, Resource, Policy, Action, Service, Job, Enum) | Qué representa o qué responsabilidad tiene, y las reglas de negocio relevantes |
| Métodos públicos y no triviales | Qué hace, reglas o efectos secundarios, excepciones que lanza |
| Migraciones | Propósito de la tabla/cambio y el **porqué** de las decisiones específicas de SQL Server (índice filtrado, FK sin cascada...) |
| Resources de Filament | Qué entidad gestiona, quién puede hacer qué (Policy) y cualquier lógica reactiva o consulta personalizada |
| Relaciones de Eloquent | Tipo genérico de retorno |
| Tests | Nombre descriptivo de la regla que se comprueba; comentarios solo para preparaciones no evidentes |
| Módulos o funcionalidades nuevas | Documento breve en `docs/<modulo>.md` (ver abajo) |

## Ejemplos

Servicio o acción con regla de negocio:

```php
/**
 * Calcula el importe final de un pedido aplicando descuentos por volumen.
 *
 * Regla: desde 10 unidades de una misma línea se aplica un 5 % de descuento.
 * Los productos inactivos se excluyen del cálculo.
 *
 * @param  Collection<int, OrderLine>  $lines
 *
 * @throws InvalidOrderException Si el pedido no tiene líneas.
 */
public function calculateTotal(Collection $lines): float
```

Modelo y relaciones:

```php
/**
 * Producto del catálogo.
 */
class Product extends Model
{
    /** @return BelongsTo<Category, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }
}
```

Migración con decisión específica de SQL Server:

```php
/**
 * Crea la tabla de productos del catálogo.
 *
 * SQL Server: `sku` admite nulos, por eso el índice único es filtrado
 * (WHERE sku IS NOT NULL); un unique normal solo permitiría un NULL.
 */
```

Resource de Filament:

```php
/**
 * Gestión de productos del catálogo en el panel de administración.
 *
 * Permisos: ver ProductPolicy. Solo el rol administrador puede borrar.
 */
class ProductResource extends Resource
```

## Cómo escribir buena documentación

- Explica el **porqué** y las reglas de negocio; el código ya dice el cómo.
- Primera línea: resumen de una frase en tercera persona ("Calcula...", "Representa...").
- Usa `@param` y `@return` solo cuando añadan información que la firma no da (tipos genéricos de colecciones, formatos, unidades). No repitas tipos obvios.
- Documenta `@throws` cuando el método lance excepciones propias de la lógica.
- Comentarios en línea solo para lógica no evidente, expresiones regulares, workarounds o rarezas de SQL Server.

## Qué evitar

- Comentar lo obvio (`// incrementa el contador`).
- Dejar código comentado.
- Mantener comentarios que ya no son ciertos: si cambias el código, actualiza su documentación en el mismo cambio.
- **Inventar reglas de negocio**. Si no las conoces, pregunta al usuario o describe solo lo que el código hace realmente.
- Reescribir documentación de código que no has tocado, salvo que sea incorrecta y esté dentro del alcance de la tarea.

## Documentación de módulo (`docs/<modulo>.md`)

Para funcionalidades nuevas o cambios de comportamiento relevantes, crea o actualiza un documento breve (si el proyecto ya tiene otro sitio para la documentación, úsalo):

1. Propósito del módulo.
2. Modelos y tablas implicadas.
3. Reglas de negocio importantes.
4. Permisos (roles y Policies).
5. Cómo probarlo (pantalla del panel o comando de tests).

No lo hagas para cambios triviales como corregir un texto o un estilo.

## Lista de comprobación antes de terminar

- [ ] Toda clase y método público nuevo o modificado tiene su documentación.
- [ ] Las migraciones nuevas explican su propósito y las decisiones de SQL Server.
- [ ] No quedan comentarios obsoletos ni código comentado.
- [ ] Si hay funcionalidad nueva, existe o se actualizó `docs/<modulo>.md`.
- [ ] `vendor/bin/pint --dirty` pasa.
