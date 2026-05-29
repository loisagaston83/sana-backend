# ADR-0016: Precedencia de `operator_id` en el trait `BelongsToOperator`

- **Estado:** Aceptada
- **Fecha:** 2026-05-28
- **Decisores:** Gastón (dev senior) + IA arquitecto (sesión T03 #2 / Generator)

## Contexto

El trait `BelongsToOperator` (ADR-0003) hoy resuelve `operator_id` de una sola forma: en el hook `creating`, si hay un `Operator` bindeado en el container (`app()->bound(App\Models\Operator::class)`), **setea** `operator_id` con el id del bindeado y **pisa** cualquier valor que el código hubiera asignado antes. El bindeo lo hace el middleware `ResolveOperator` por request HTTP (lee `X-Operator-Id`, valida membership, bindea). Fuera de request (sin operator bindeado), el hook no hace nada y deja `operator_id` como esté (incluso `null`). Esta política — anclada en ADR-0003 y CA-G-06, *"never from request body"* — fue correcta mientras el único origen legítimo de `operator_id` era el contexto de auth.

T03 cambia el escenario: introduce **seeders Eloquent** y **entidades hijas con cadenas transitivas** (`responsible → sucursal → generator → operator`) que necesitan **setear o heredar `operator_id` por código de confianza, fuera de un request**. Con el comportamiento actual, un seeder sin operator bindeado deja `operator_id` en `null` silenciosamente (rompe la FK o produce datos sin tenant), y no hay forma de heredar el tenant del padre ni de detectar una asignación cruzada por error de código.

Hace falta una política de precedencia explícita que: (a) preserve intacta la prohibición request-body de ADR-0003, (b) habilite asignación/herencia por código fuera de request, y (c) **falle ruidosamente** ante cualquier choque de tenants en vez de pisar en silencio.

## Decisión

`BelongsToOperator` resuelve `operator_id` con la siguiente **precedencia en 4 niveles + guardrail transversal**:

**N1 — Request body → NUNCA.**
El trait no lee `operator_id` del input del request. Esa garantía la dan el middleware y la validación (Form Requests), no este ADR. **ADR-0003 / CA-G-06 siguen vigentes e intactos.**

**N2 — Discriminador de contexto.**
La rama de resolución se decide por: ¿hay un `Operator` bindeado en el container (`app()->bound(App\Models\Operator::class)`)? El middleware `ResolveOperator` lo bindea en el contexto HTTP scopeado. Seeders / consola / tests normalmente **no** lo bindean.

**N3 — CON `Operator` bindeado (contexto de request): el bindeado es SOBERANO.**
- Si además hay un `operator_id` explícito asignado por código y **difiere** del bindeado → **EXCEPCIÓN** (intento cross-tenant). No se pisa en silencio.
- Si el explícito coincide con el bindeado, o no hay explícito → usa el bindeado.

**N4 — SIN `Operator` bindeado (fuera de request):**
- Si hay `operator_id` explícito por código → **gana el explícito**.
- Si no hay explícito → **hereda del padre** (relación, p. ej. `generator->operator_id` para un `responsible`).
- Si no hay explícito ni padre del que heredar → **EXCEPCIÓN**. No se inventa un tenant por default.

**Guardrail transversal.**
Siempre que existan dos fuentes de `operator_id` y **choquen** (explícito ≠ bindeado en N3, o explícito ≠ padre en N4), la resolución termina en **EXCEPCIÓN**. La regla es nunca pisar callado un tenant con otro.

### Alcance del discriminador (`Operator` bindeado ≡ "request context")

El bindeo de `Operator` en el container es un **proxy de "estamos en contexto de request scopeado a un tenant"**. Si en el futuro un job / proceso bindea deliberadamente un `Operator` para scopearse a un tenant (p. ej. un job que procesa datos de un operador específico), caerá **a propósito** en la rama N3 (bindeado soberano, con guardrail cross-tenant). Esto es **comportamiento deseado**, y se documenta acá para que sea una decisión consciente y no un efecto colateral accidental del discriminador.

### Relación con ADR-0003

Este ADR **refina el comportamiento interno** del trait `BelongsToOperator` **fuera del contexto de request** (asignación por código y herencia de padre). **No modifica ni reabre ADR-0003**: la prohibición de tomar `operator_id` del request body (N1) es de ADR-0003 / CA-G-06 y queda exactamente como está. ADR-0003 permanece en estado Aceptada, sin `Superseded`.

### Excepción dedicada

Los casos cross-tenant (N3/N4 con choque) y el caso "sin contexto ni padre" (N4) lanzan una excepción de dominio dedicada, **propuesta** como `App\Exceptions\CrossTenantAssignmentException` (namespace `App\Exceptions`, alineado con la convención Laravel del repo). Este ADR solo la **nombra**; su implementación, mensaje y mapeo HTTP se definen en el ciclo de código de T03 #2.

## Consecuencias

- El trait `BelongsToOperator` **se va a extender**: deja de pisar siempre el explícito, suma herencia desde el padre y suma el lanzamiento de excepciones en los choques y en el caso sin-contexto-ni-padre.
- El cambio afecta a **toda entidad que use el trait** (actualmente las entidades de dominio con `operator_id`). Por eso la **verificación de regresión con la suite completa** es parte obligatoria del ciclo de código que implemente esta decisión, no un paso opcional.
- Aparece una nueva excepción de dominio (`CrossTenantAssignmentException`) que habrá que mapear a una respuesta HTTP coherente (probable 409/422) en el handler — fuera del alcance de este ADR.
- Los seeders Eloquent de T03 deben asignar `operator_id` explícito o construir las entidades hijas a través de su padre (para que N4 herede), o fallarán ruidosamente — comportamiento buscado.
- El comportamiento previo "sin operator bindeado, deja `operator_id` como esté (incluso null) en silencio" **se elimina**: a partir de este ADR, fuera de request sin explícito ni padre es un error, no un no-op.

## Referencias

- ADR-0003 — Multi-tenant a nivel Operador (vigente; este ADR lo refina, no lo supersede).
- ADR-0012 — Spatie teams mode (contexto de tenant activo).
- ADR-0015 — Auditoría owen-it; el `operator_id` resuelto alimenta también el tag de scope del audit trail (T03).
- CA-G-06 — prohibición de `operator_id` desde request body.
- Trait `app/Models/Concerns/BelongsToOperator.php` y middleware `app/Http/Middleware/ResolveOperator.php`.
- Migración `generators` (`operator_id` FK a `operators`, `cascadeOnDelete`) — primer hijo directo que ejercita la herencia N4.
