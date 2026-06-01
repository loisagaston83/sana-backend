# ADR-0019: Acceso de soporte del super-admin dentro de un operador, sin membresía

- **Estado:** Aceptada
- **Fecha:** 2026-06-01
- **Decisores:** Gastón (dev senior) + IA arquitecto (sesión V19 / pre-T04)

## Contexto

El super-admin global (rol `super-admin`, `team_id=null`; autorización vía
`Gate::before`, team-independiente) es, por defecto, un actor **solo-plataforma**:
opera sobre rutas sin operador (gestión de operadores, alta de usuarios globales,
catálogos), que en `routes/api.php` ya viven en el grupo `auth:sanctum` sin
`resolve.operator`.

Se reserva un caso de uso adicional: **soporte / data-fix dentro de un operador**
(inspección y corrección puntual sobre datos tenant-scoped de un operador X). Hoy
`ResolveOperator` exige una fila `active` en `operator_user` para todo acceso tenant
y devuelve 403 si no existe (implementa literalmente ADR-0003). El super-admin NO
tiene —ni debe tener— membresías `operator_user` sembradas (ADR-0017: User global;
las membresías son de operación real). Por tanto, hoy el super-admin queda **cercado
de las rutas tenant por la capa de tenancy** (no por la de autorización).

Este ADR decide cómo se abre, de forma controlada, esa puerta de soporte.

## Decisión

**D1 — Mecanismo separado, no rama en el guardrail.**
El acceso de soporte se implementa como un **grupo de rutas dedicado** + un
middleware propio (p.ej. `support.resolve`), distinto de `resolve.operator`.
`resolve.operator` NO se modifica: su camino común queda sin ramas de super-admin.
El middleware de soporte: exige actor super-admin global; resuelve el operador del
header `X-Operator-Id`; **NO** consulta `operator_user` (sin membresía); bindea el
`Operator` y, si el flujo lo requiere, setea el team context de Spatie por esta vía
(ver D4).

**D2 — Sin membresía, por diseño.**
El super-admin accede a soporte **sin** fila en `operator_user`. No se siembran ni
mantienen membresías sintéticas del super-admin (descarta la alternativa "membresía
explícita": frágil en onboarding, ensucia "quién pertenece a op X", contradice D3).

**D3 — Auditoría: actor + tag explícitos.**
Toda acción de soporte audita con **tag = `operator_id`** del operador intervenido
**y** actor registrado **como super-admin** (distinguible de un usuario del operador).
El audit trail debe permitir leer "el super-admin intervino el operador X", no
confundirse con un miembro.

**D4 — RESERVADO, no construido en SANA-1 / T04.**
Esta es una decisión de **diseño reservado**: T04 (auth real) NO construye el grupo
de soporte ni `support.resolve`. T04 implementa solo el acceso tenant normal (usuario
con membresía). El mecanismo de soporte se construye cuando exista un caso concreto;
este ADR fija su forma para no reabrir la discusión entonces.

## Relación con ADRs previos

- **ADR-0003** (Multi-tenant) afirma: "Un usuario sin operadores no puede operar nada
  — el middleware rechaza con 403". Este ADR **acota** esa regla: vale para todo actor
  **excepto** el super-admin global accediendo vía el mecanismo de soporte de D1.
  ADR-0003 **NO se reabre ni se supersede**: su regla general sigue vigente para el
  100% de los actores de operación; este ADR documenta la única excepción, alineada
  con el espíritu de ADR-0003 línea 47 (que ya admite que un admin global opere fuera
  del scope vía un método explícito — acá se extiende ese principio del plano de datos
  al plano de ruteo).
- **ADR-0012** (Spatie teams): hoy `setPermissionsTeamId` lo setea `resolve.operator`.
  El grupo de soporte no usa ese middleware; el super-admin autoriza por `Gate::before`
  (team-independiente), así que no necesita team_id para autorización. Si el flujo de
  soporte tocara roles scopeados a operador, el middleware de soporte deberá setear el
  team context por su cuenta. Restricción de implementación futura (D4).
- **ADR-0016** (precedencia operator_id): un data-fix que cree/modifique entidades debe
  bindear correctamente el `operator_id` del operador intervenido, o disparará
  `CrossTenantAssignmentException`. El flujo de soporte respeta el guardrail, no lo evade.
- **ADR-0017** (User global): coherente — el super-admin no tiene `operator_id` propio
  ni membresía; el acceso de soporte no contradice la naturaleza global de User.
- **ADR-0020** (super-admin vía `Gate::before`): formaliza la autoridad global del
  super-admin sobre la que se apoya D1 de este ADR.

## Consecuencias

- `resolve.operator` permanece como guardrail limpio, sin ramas de seguridad de
  super-admin (minimiza el filo, alineado con el gate calibrado §7).
- El filo de "acceso sin membresía" queda **aislado y nombrado** en un mecanismo
  explícito, no diluido en el hot-path.
- Pickup completado sigue inmutable: un data-fix de soporte NO mutará pickups
  completados directamente; las correcciones van por `PickupCorrection` con aprobación.
  El alcance de write del soporte se acota cuando se construya (D4).
- Deuda latente nombrada: la semántica de `status` active/revoked de `operator_user`
  no está definida en ningún ADR (0017 solo la menciona). No bloquea soporte; queda
  registrada para un ADR futuro si la semántica de transición se vuelve relevante.

## Alternativas descartadas

- **Membresía explícita del super-admin** en cada operador: frágil (acopla cada
  onboarding), mala auditabilidad (se ve como miembro normal), choca con D3.
- **Bypass dentro de `resolve.operator`** (`if super-admin → saltea check`): mete una
  rama de seguridad en el hot-path probado; la menos auditable; rechazada por §7.

## Referencias

- ADR-0003 (regla del 403 que este ADR acota), ADR-0012, ADR-0016, ADR-0017.
- ADR-0020 (super-admin vía `Gate::before`).
- Middleware `ResolveOperator` (`app/Http/Middleware/ResolveOperator.php`).
- `routes/api.php` (grupos público / auth-only / auth+resolve.operator).
