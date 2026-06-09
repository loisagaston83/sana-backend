# ADR-0028: Asignación de roles a usuarios por el Administrativo (scope operador)

- **Estado:** Propuesta
- **Fecha:** 2026-06-09
- **Decisores:** Dev Senior + PM

## Contexto

El sistema de permisos (Spatie `laravel-permission` en teams mode — ADR-0002, ADR-0012)
tiene un **catálogo cerrado** de permisos (`app/Auth/Permissions.php`) y una **matriz
rol→permiso** definida por seed (`RoleSeeder`, 5 roles de negocio + `super-admin`). Hoy
la **asignación de roles a usuarios solo ocurre en seeders** (`assignRole` en
`UserSeeder`/`DriverSeeder`/`SuperAdminSeeder`); **no hay endpoint** para asignar roles en
runtime, ni vista en el front. Operar con usuarios reales (altas, cambios de rol) sin
tocar seed/deploy no es viable así.

De un relevamiento previo (read-only) salieron tres alcances posibles de "administrar
permisos": **(A)** editar el catálogo, **(B)** editar la matriz rol→permiso, **(C)**
asignar roles a usuarios. Este ADR cubre **solo el alcance C**. A queda en código/seed
(los `can:` referencian los strings del catálogo; editarlos en runtime los
desincronizaría). B, si alguna vez se administra por UI, es plataforma → super-admin
(post-MVP, atado a ADR-0019); por ahora vive en seed.

Restricciones vigentes: autorización **siempre por permiso, nunca por rol**
(constitución, ADR-0002); el `super-admin` es autoridad global/técnica sin membresía y
**no participa** de este módulo (ADR-0019/0020); `User` es entidad global con pertenencia
N:N a operadores (ADR-0017) y los roles se asignan **por par (usuario, operador)** vía
`model_has_roles.team_id`. El flujo F2 (`flujos/sana-1-auth.md`) ya anticipa que el
Administrativo asigna rol al crear usuarios.

Definiciones de producto tomadas para este ADR:
- **Solo roles operativos** son asignables por el Administrativo (no puede fabricar
  Administrativos ni super-admins).
- **Un rol por par (usuario, operador)** ("rol principal").

## Opciones consideradas

### Opción 1 — Status quo (roles solo por seed)
Rechazada: no escala. Toda alta o cambio de rol exigiría editar seeders y redeploy.

### Opción 2 — Asignación libre por el Administrativo (cualquier rol)
El Administrativo asigna cualquiera de los 5 roles, incluido Administrativo. Rechazada:
**escalada de privilegios** — un admin puede fabricar pares o auto-elevar a otros.

### Opción 3 — Asignación acotada, gateada por permiso dedicado (elegida)
Permiso nuevo y explícito, lista blanca de roles operativos, scope por operador y sin
auto-modificación. Cumple la regla de autorización por permiso y minimiza la superficie
de escalada.

## Decisión

Se adopta la **Opción 3**, con estas reglas:

### Permiso
- Nuevo permiso **`role.assign`** en `Permissions.php`, asignado al rol **Administrativo**
  en `RoleSeeder`. La capacidad se gatea por `can('role.assign')` (Gate::authorize, honra
  el `Gate::before` del super-admin), **nunca** por nombre de rol.
- Es un permiso **separado** de `user.*` (ver/editar datos del usuario ≠ cambiar su
  autorización), para poder segregarlos a futuro.

### Roles asignables (lista blanca, server-side)
- Asignables: **Recolector, Operador, Gerencia, Generador**.
- **NO** asignables por este permiso: **Administrativo** (lo otorga super-admin/seed) y
  **super-admin** (global/técnico, ADR-0019/0020).
- La lista blanca se valida en el **back** (no solo en la UI); un intento fuera de ella
  es 422.

### Cardinalidad
- **Un único rol** por par (usuario, operador). Asignar **reemplaza** (sync) el rol previo
  del usuario en el operador activo, no acumula.

### Scope e invariantes
- El Administrativo solo asigna **dentro del operador activo** (resuelto por
  `resolve.operator`) y a usuarios que **pertenecen** a ese operador (membresía activa).
- El `team_id` de la asignación = operador activo.
- **Anti-auto-modificación:** un Administrativo **no puede cambiar su propio rol** (evita
  lockout y auto-degradación/escalada).
- La asignación queda **auditada** (owen-it/laravel-auditing, ADR-0015).

### Contrato del endpoint
- `PATCH /api/v1/users/{uuid}/role` — grupo `['auth:sanctum','resolve.operator']`,
  `->middleware('can:role.assign')`.
- Request: `{ "role": "<nombre de rol operativo>" }`.
- Response 200: `UserResource` (ADR-0022) con el rol efectivo actualizado.
- Errores: **422** `role_not_assignable` (rol fuera de la lista blanca o inexistente);
  **403** `operator_access_denied` (usuario objetivo no pertenece al operador) / intento
  de auto-modificación; **404** usuario inexistente en el operador.
- Side effects: upsert en `model_has_roles` (team = operador), evento de auditoría.
- *Nota:* el alta de usuario (F2) es adyacente y reusará la misma lista blanca y reglas al
  asignar rol en la creación; queda fuera del núcleo de este ADR.

## Consecuencias

### Positivas
- Habilita gestión operativa real de roles sin tocar seed/deploy.
- Segregación de funciones y anti-escalada **explícitas** y validadas server-side.
- Cumple la regla de autorización por permiso; el scope por operador reusa teams mode.

### Negativas / incómodas
- Suma un permiso al catálogo → cambio de código + **re-seed** (Permissions + RoleSeeder).
- El Administrativo **no puede crear otro Administrativo**: el onboarding de un nuevo
  Administrativo requiere super-admin/seed (fricción aceptada a cambio de seguridad).
- "Un rol por operador" excluye casos multi-rol legítimos (diferido; el modelo lo soporta).
- La **lista blanca de roles asignables vive en código** (acoplada al catálogo de roles):
  al sumar un rol nuevo hay que decidir explícitamente si es asignable.

### Neutrales
- La **UI del front** (vista de gestión + selector de rol gateado por `can('role.assign')`)
  es alcance aparte, downstream de este contrato.

## Referencias

- ADR-0002 — Auth Sanctum + Spatie (autorización por permiso).
- ADR-0012 — Spatie teams mode (scope por operador).
- ADR-0015 — Auditoría con owen-it/laravel-auditing.
- ADR-0017 — User global con pertenencia N:N a operadores.
- ADR-0019 / ADR-0020 — super-admin sin membresía / autoridad vía Gate::before.
- ADR-0022 — API Resources como convención de salida.
- `app/Auth/Permissions.php`, `database/seeders/RoleSeeder.php` — catálogo y matriz.
- `docs/01-disenar/flujos/sana-1-auth.md` §F2 — alta de usuario por Admin (adyacente).
- Constitución — autorización siempre por permiso, nunca por nombre de rol.
