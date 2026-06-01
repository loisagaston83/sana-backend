# ADR-0020: Super-admin como autoridad global vía Gate::before (no rol Spatie con permisos enumerados)

- **Estado:** Aceptada
- **Fecha:** 2026-06-01 (registro; decisión implementada en V18, commit b874613)
- **Decisores:** Gastón (dev senior) + IA arquitecto (sesión V18 / auth set)

## Contexto

SANA necesita un actor con autoridad total cross-operador (super-admin de
plataforma). La tabla `users` no tiene columna de flag para esto (ADR-0017: User es
global, sin `operator_id` ni flags de rol en la fila). Spatie corre en teams mode
(ADR-0012): los roles se scopean por `team_id` de la asignación. Modelar el
super-admin como un rol Spatie con permisos enumerados obligaría a mantener esa lista
sincronizada con el catálogo completo de permisos y a resolver cómo un rol "cruza"
todos los teams — fricción innecesaria para un actor que, por definición, puede todo.

Se contrasta con los 5 roles de negocio (Administrativo, Recolector, Operador,
Gerencia, Generador): esos son globales (`team_id=null`) pero **NO cruzan tenants** —
el scope lo da el `team_id` de la asignación en `model_has_roles` vía el flujo normal
de Spatie. El super-admin es el único actor que sí cruza.

## Decisión

**D1 — Autoridad vía `Gate::before`, no vía permisos enumerados.**
En `AppServiceProvider::boot` se registra un `Gate::before` que concede TODA habilidad
al super-admin global. Las verificaciones `can('x.y')` del resto del código siguen
funcionando sin cambios: el super-admin las pasa todas por esta vía. No hay lista de
permisos del super-admin que mantener; agregar un permiso nuevo no requiere tocarlo.

**D2 — Identificación por rol `super-admin` con `team_id=null`.**
El super-admin se identifica por tener el rol `super-admin` global (`team_id=null`),
no por una columna/flag en `users`. `isGlobalSuperAdmin()` chequea ese rol por nombre.
El rol existe como **marcador de identidad**, no como portador de permisos enumerados.

**D3 — Chequeo team-independiente.**
La verificación del super-admin es independiente del team context: togglea
`teams=false` para consultar el rol global y lo restaura en `finally`. Su autoridad es
cross-team por definición, así que no puede depender del `team_id` activo.

**D4 — `Gate::before` devuelve `null` para no-super-admin.**
Para todo actor que no sea super-admin, el callback devuelve **`null`** (NO `false`),
de modo que NO corta la cadena de autorización y las policies/permisos normales
siguen evaluándose. Devolver `false` bloquearía a todos los demás actores.

## Relación con ADRs previos

- **ADR-0002** (Sanctum + Spatie laravel-permission): el super-admin NO se modela como
  rol Spatie con permisos enumerados; es un override de `Gate::before`. Coexiste con
  Spatie, no lo reemplaza.
- **ADR-0012** (Spatie teams mode): el chequeo del super-admin es team-independiente
  (D3), a diferencia de los roles de negocio que sí dependen del team de la asignación.
- **ADR-0017** (User global): coherente — sin flag de columna; el super-admin es global
  como el propio User.
- Este ADR **no reabre** ningún ADR previo. Formaliza una decisión ya implementada
  (commit b874613) que hasta ahora vivía solo en commits y `tasks.md`.

## Consecuencias

- **Autorización (¿puede?) desacoplada de tenancy (¿en qué operador?).** `Gate::before`
  responde la primera globalmente; `ResolveOperator` responde la segunda. El
  super-admin pasa toda autorización pero igual queda cercado de rutas tenant por
  falta de membresía (ADR-0019), salvo el flujo de soporte reservado.
- Cero mantenimiento de lista de permisos del super-admin.
- Los roles de negocio globales NO heredan el cruce de tenants del super-admin —
  contraste probado con assert fuerte (super-admin cruza; rol de negocio no, con
  instancia fresca entre teams).
- **Footgun nombrado:** `Gate::before` es un override potente; D4 (devolver `null`, no
  `false`) es la guarda crítica. Cualquier cambio en ese callback toca el guardrail de
  autorización → gate humano por §7.

## Alternativas descartadas

- **Rol Spatie `super-admin` con todos los permisos enumerados:** obliga a sincronizar
  la lista con el catálogo completo y a resolver el cruce de teams; alto mantenimiento.
- **Flag de columna en `users`** (p.ej. `is_super_admin`): contradice ADR-0017 (users
  sin columnas de rol/scope); requiere migración y guarda de schema.

## Referencias

- `Gate::before` en `app/Providers/AppServiceProvider.php` (commit b874613).
- Seeders: `RoleSeeder` (rol `super-admin` global), `SuperAdminSeeder` (usuario ancla,
  password env fail-fast).
- ADR-0002, ADR-0012, ADR-0017, ADR-0019 (acceso de soporte que se apoya en este Gate).
