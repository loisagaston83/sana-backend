# Implementation Plan: SANA-1 — Auth + multi-tenant + CRUDs base

**Branch**: `feature/SANA-1-auth-multi-tenant` | **Date**: 2026-05-27 | **Spec**: [`spec.md`](./spec.md)

**Input**: Feature specification from `.specify/specs/001-auth-multi-tenant/spec.md`

**Note**: Phase 0 (research) completa en [`research.md`](./research.md). Este plan es la entrada a Phase 1
(Design & Contracts). El Technical Context y el Constitution Check transcriben decisiones **ya fijadas**
por la constitución (`.specify/memory/constitution.md`) y los ADRs 0001-0013; no introducen decisiones nuevas.

## Summary

SANA-1 establece la base de identidad, autorización y datos maestros del MVP: (1) autenticación
cookie-based con Sanctum y resolución del operador activo por request; (2) aislamiento multi-tenant
estricto por `operator_id`; (3) CRUDs de las entidades maestras (Usuarios, Generadores + Sucursales +
Responsables, Choferes, Vehículos, Plantas) que el resto del sistema da por existentes.

**Enfoque técnico** (de research §A + §G): Laravel 12 + Sanctum cookie-based + `spatie/laravel-permission`
en **modo teams** (`team_id = operator_id`, ADR-0012); multi-tenant por columna `operator_id` con trait
`BelongsToOperator` (global scope + auto-set) y middleware `ResolveOperator` que lee `X-Operator-Id`
(ADR-0003); autorización siempre por permiso (`$user->can(...)`, nunca por rol); doble régimen de CAA
Operator/Generator (ADR-0013); bajas lógicas; auditoría con `owen-it/laravel-auditing` incluyendo eventos
de auth vía custom audits. Las entidades de SANA-1 son **online** (UUID server-side con `HasUuids`); la
familia Pickup offline (ADR-0007) **no** pertenece a esta feature.

## Technical Context

**Language/Version**: PHP 8.2+

**Primary Dependencies**: Laravel 12 · `laravel/sanctum` (cookie-based SPA) · `spatie/laravel-permission`
(teams mode) · `owen-it/laravel-auditing` · `darkaonline/l5-swagger` · `maatwebsite/excel` (no se ejerce en
SANA-1). *Source:* CLAUDE.md, Constitución Art. I, ADR-0001/0002/0012.

**Storage**: MySQL — DB `sana` (MariaDB 11.3+ en local, driver `mysql`, InnoDB + utf8mb4 explícito por
ADR-0010). `SESSION_DRIVER=file` (ADR-0011, sin tabla `sessions`), `CACHE_STORE=file`,
`QUEUE_CONNECTION=database`. Sin Redis en MVP.

**Testing**: PHPUnit (`php artisan test`). Obligatorios (Constitución Art. IV): aislamiento multi-tenant
(operador X no ve/modifica datos de Y), permisos (403 sin permiso, 401 sin auth), feature tests para todo
endpoint que cambia estado, unit tests de Services.

**Target Platform**: Servidor Linux (backend API REST). El frontend Vue 3 vive en repo separado
(`sana-front`). *Source:* research §A, ADR-0001.

**Project Type**: web service (backend API). Estructura por bounded context (Constitución Art. II).

**Performance Goals**: sin objetivos de req/s definidos para SANA-1. SLA global 95% uptime mensual
(ADR-0008). N/A para el diseño de esta feature.

**Constraints**: auth cookie-based HttpOnly (sin tokens en JS, REGLA-002); `GET /sanctum/csrf-cookie`
antes de `POST /login`; aislamiento multi-tenant sin excepciones (REGLA-014); bajas lógicas (REGLA-031);
timestamps UTC en DB renderizados en `operator.default_timezone`; coordenadas `DECIMAL(10,7)` WGS84.

**Scale/Scope**: MVP. Crítico para demo Iraola (5-jun-2026). Sin metas de escala; índices por `operator_id`
para mantener performance (ADR-0003).

## Constitution Check

*GATE: evaluado pre-diseño y re-evaluado post-diseño (Phase 1). Sin violaciones → sin Complexity Tracking.*

| Artículo | Requisito | Estado | Nota |
|---|---|---|---|
| I — Stack | Laravel 12 / MySQL / Sanctum + Spatie / queue DB / cache file | ✅ PASS | Sin dependencias fuera de lista; Spatie teams mode justificado por ADR-0012 |
| II — Arquitectura | FormRequest → Controller (skinny) → Service → Model → Resource; auth en la ruta | ✅ PASS | Diseño de contracts respeta la separación; middleware en grupos de ruta |
| III — UUIDs offline | dos IDs solo en entidades offline | ✅ PASS (N/A) | SANA-1 no tiene entidades offline; usa `HasUuids` server-side |
| IV — Tests | aislamiento multi-tenant + permisos obligatorios | ✅ PASS | Comprometidos en quickstart y tasks |
| V — Reglas de negocio | CAA vencido bloquea operaciones | ✅ PASS | Doble CAA (ADR-0013); captura en SANA-1, bloqueo aplicado por policy |
| VI — Convenciones | inglés en código, español rioplatense user-facing, permiso por permiso, Pint, UTC, DECIMAL(10,7) | ✅ PASS | Naming inglés prevalece (research §E); error format `{code, message}` |
| VII — Git y PRs | branch `feature/SANA-N-*`, commits con scope | ✅ PASS | Branch correcta. Flujo de PR (develop vs main) es proceso, no diseño — fuera de Phase 1 |
| VIII — Won't Have | sin SIMEL/AFIP/RAG/CV/nativa | ✅ PASS | Nada de eso en SANA-1 |
| IX — Agentes V2 | Services en namespaces extraíbles | ✅ PASS con nota | SANA-1 es plataforma + datos maestros; los namespaces de agente (Trazabilidad/Logistica/Reportes) empiezan a poblarse desde SANA-3/4/5. Services de SANA-1 se organizan por bounded context (Art. II) |
| X — SDD | flujo spec-kit | ✅ PASS | Esta es la Phase 1 del flujo |

**Resultado:** sin violaciones. No se requiere Complexity Tracking.

## Project Structure

### Documentation (this feature)

```text
.specify/specs/001-auth-multi-tenant/
├── plan.md              # Este archivo (Phase 1)
├── research.md          # Phase 0 (con resoluciones §G)
├── spec.md              # Spec de la feature
├── data-model.md        # Phase 1 — entidades SANA-1 reconciliadas
├── quickstart.md        # Phase 1 — setup + flujo de validación
└── contracts/           # Phase 1 — contratos por bounded context (Markdown)
    ├── README.md
    ├── auth.md
    ├── account.md
    ├── users.md
    ├── generators.md
    ├── fleet.md
    ├── plants.md
    └── catalogs.md
```

### Source Code (repository root)

```text
app/
├── Http/
│   ├── Controllers/Api/
│   │   ├── Auth/         # Login, Logout, ForgotPassword, ResetPassword, Activation
│   │   ├── Account/      # Me, MeOperators, ChangePassword
│   │   ├── Users/        # User CRUD + suspend/reactivate/resend-activation
│   │   ├── Generators/   # Generators + Sucursales + Responsibles
│   │   ├── Fleet/        # Vehicles + Drivers
│   │   ├── Plants/
│   │   └── Catalogs/     # ResidueTypes (read-only)
│   ├── Requests/         # FormRequests (validación por endpoint)
│   ├── Resources/        # API Resources (forma de salida JSON)
│   └── Middleware/
│       └── ResolveOperator.php   # lee X-Operator-Id, valida pertenencia, setea team_id de Spatie
├── Services/
│   ├── Auth/             # AuthService, PasswordService, ActivationService, LockoutService
│   ├── Identity/         # UserService, OperatorContextService
│   └── MasterData/       # GeneratorService, SucursalService, ResponsibleService,
│                         #   VehicleService, DriverService, PlantService
├── Models/
│   ├── Concerns/
│   │   └── BelongsToOperator.php  # global scope + auto-set operator_id en creating
│   └── *.php             # User, Operator, OperatorUser, Generator, GeneratorSucursal, ...
├── Auth/
│   └── Permissions.php   # catálogo de permisos en código (ADR-0002)
└── Policies/

database/
├── migrations/           # users, operators, operator_user, Spatie (teams), generators, ...
└── seeders/
    ├── PermissionSeeder.php   # permisos + 5 roles del sistema (CA-G-09, idempotente)
    ├── OperatorSeeder.php     # provisión de operators (NC-8)
    ├── SuperAdminSeeder.php   # primer usuario administrativo (NC-8)
    └── ResidueTypeSeeder.php  # catálogo de tipos de residuo

tests/
├── Feature/              # Auth, MultiTenantIsolation, Permissions, CRUDs
└── Unit/                 # Services (lógica de negocio)
```

**Structure Decision**: backend API monolítico modular por bounded context (Constitución Art. II).
Multi-tenant transversal vía trait `BelongsToOperator` + middleware `ResolveOperator` (ADR-0003). Los
namespaces de Services preparan la extracción de agentes V2 (Art. IX) sin imponerlos donde aún no aplica.

## Complexity Tracking

> Sin violaciones de constitución. Tabla no aplica.

| Violation | Why Needed | Simpler Alternative Rejected Because |
|-----------|------------|-------------------------------------|
| — | — | — |
