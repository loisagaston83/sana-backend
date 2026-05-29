# ADR-0017: User como entidad global con pertenencia N:N a operadores

- **Estado:** Aceptada
- **Fecha:** 2026-05-29
- **Decisores:** Gastón (dev senior) + IA arquitecto (sesión T03 #3 / User)

## Contexto

A diferencia de Operator y Generator (creados de cero en T03), `User` ya existe en el repo como modelo de auth: `extends Illuminate\Foundation\Auth\User as Authenticatable`, con `HasApiTokens` (Sanctum), `HasFactory` y `Notifiable`.

La tabla `users` **no tiene `operator_id`**. La migración `2026_05_28_022102_add_sana_fields_to_users_table` lo dice de forma textual: *"usuarios globales con pertenencia n:m a operadores vía operator_user. NO lleva operator_id"*. Esa decisión está blindada por `UsersSchemaTest::has_soft_delete_but_no_operator_id`, que afirma explícitamente la ausencia de la columna.

La pertenencia User↔Operator vive en la tabla `operator_user` (`operator_id`, `user_id`, `status` enum active/revoked, `joined_at`, `timestamps`, unique compuesto `idx_operator_user`). Hoy esa relación se consume **solo por query cruda** en el middleware `ResolveOperator` (`DB::table('operator_user')->where(...)`); no hay un `belongsToMany` escrito en ningún modelo.

Esto plantea la pregunta que gobierna todo #3: ¿User encaja en el patrón de dominio de T03 (`BaseAuditableModel` + `BelongsToOperator`), o es un caso distinto? La maquinaria existente asume un `operator_id` en la propia fila — tanto el hook `creating` como el global scope de `BelongsToOperator` (ADR-0016), y el tag de scope por defecto de `BaseAuditableModel` (T03 #2d). `users` no tiene esa columna y pertenece a varios operadores a la vez.

## Decisión

**D1 — User es entidad GLOBAL, no hijo de tenant.**
`User` NO lleva `BelongsToOperator` ni global scope de operador. No tiene `operator_id` que filtrar ni auto-setear. El filtrado de usuarios por operador, cuando haga falta, se resuelve con un **join explícito a `operator_user`** (query del caso de uso), nunca con un global scope de columna.

**D2 — Pertenencia N:N materializada como `belongsToMany`.**
La relación User↔Operator se modela en ambos lados sobre `operator_user`: `User::operators()` y `Operator::users()`, ambos `belongsToMany` con `withPivot('status', 'joined_at')` y `withTimestamps()`. Esto da una API Eloquent para la membresía que hoy solo existe como query cruda.

**D3 — Auditoría con tag = id propio.**
`User` se audita vía owen-it. Como entidad global, su tag de scope es su **PROPIO id**, no un `operator_id` (que no tiene). Es el mismo criterio de "tag = id propio" que aplica Operator (la raíz del tenant), por la misma razón de fondo: User no pertenece a un único tenant.

**D4 — Excepción de jerarquía: User NO extiende `BaseAuditableModel`.**
`User` ya extiende `Authenticatable` (base obligatoria del framework de auth) y PHP no tiene herencia múltiple, así que no puede extender también `BaseAuditableModel`. Por eso User aplica owen-it **directo**: `implements OwenIt\Auditing\Contracts\Auditable` + `use OwenIt\Auditing\Auditable` (el trait), y define `generateTags()` como **método de clase** — que gana sobre el `generateTags()` del trait de owen-it sin necesidad de `insteadof` (el mismo mecanismo que usaba Operator antes de la extracción a `BaseAuditableModel` en T03 #2d). Esta duplicación mínima de `generateTags()` es inevitable dada la jerarquía de auth y se acepta **solo para User**.

## Relación con ADRs previos

- **ADR-0016** (precedencia de `operator_id` en `BelongsToOperator`): **no aplica a User**, porque User no lleva ese trait (D1).
- **`BaseAuditableModel`** (T03 #2d): **no se usa en User** por la restricción de herencia (D4).
- Este ADR **no reabre** ningún ADR previo. ADR-0003 (multi-tenant por columna) sigue describiendo las entidades de dominio que sí tienen `operator_id`; User es la excepción global, documentada acá.

## Consecuencias

- Un modelo de dominio **sin `BelongsToOperator`** (User) es **deliberado, no un olvido**. Este ADR es la referencia que lo justifica; futuras revisiones no deben "corregirlo" agregándole el trait.
- User es auditable pero **no extiende `BaseAuditableModel`** — D4 explica por qué, y queda una duplicación mínima y consciente de `generateTags()` acotada a User.
- El tag de auditoría de User es su id propio: el audit trail de un usuario no se scopea a un operador (coherente con que User es global y con que la tabla `audits` tampoco lleva `operator_id`, ADR-0015).
- **Pendiente fuera de este ADR** (deuda de auth, posible otro ticket):
  - `HasRoles` de Spatie **no está** aplicado a `User`, pese a que `ResolveOperator` ya llama `setPermissionsTeamId`. Habrá que cablearlo.
  - `ResolveOperator` usa una query cruda contra `operator_user` que la relación `belongsToMany` de D2 podría reemplazar (refactor opcional, no bloqueante).

## Referencias

- ADR-0003 — Multi-tenant a nivel Operador (entidades con `operator_id`; User es la excepción global).
- ADR-0015 — Auditoría owen-it (`audits` sin `operator_id`).
- ADR-0016 — Precedencia de `operator_id` en `BelongsToOperator` (no aplica a User).
- Migración `2026_05_28_022102_add_sana_fields_to_users_table` (users sin `operator_id`).
- Migración `2026_05_28_024159_create_operator_user_table` (N:N con metadata).
- Middleware `ResolveOperator` (consumo actual de la membresía vía query cruda).
- `UsersSchemaTest::has_soft_delete_but_no_operator_id` (guarda de schema de la decisión).
