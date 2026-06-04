# Implementation Plan: SANA-3 — Planificación de rutas

**Branch**: `feature/SANA-3-rutas-planificacion` | **Date**: 2026-06-04 | **Spec**: [`spec.md`](./spec.md)

**Input**: Feature specification from `.specify/specs/003-rutas-planificacion/spec.md`

**Note**: El Technical Context y el Constitution Check transcriben decisiones **ya fijadas** por la
constitución (`.specify/memory/constitution.md`) y los ADRs 0023 (máquina de estados de Route) y 0024
(lock window + materialización), más el borrador de modelo `docs/01-disenar/data-model-sana-3.md`. No
introducen decisiones nuevas. Phase 0 (research) consolida esas decisiones en [`research.md`](./research.md).

## Summary

SANA-3 agrega la planificación de la operación: el **Administrativo** define **plantillas recurrentes**
(RouteTemplate) y registra **solicitudes bajo demanda** (PickupRequest), de las que el sistema
**materializa rutas concretas del día** (Route) con paradas en sucursales (RouteStop). El Administrativo
asigna chofer y vehículo **manualmente** y **publica** la ruta; un proceso programado la **bloquea
automáticamente 24h antes** de su ejecución. La ruta publicada queda disponible para el Recolector
asignado (su ejecución es SANA-4).

**Enfoque técnico** (research §A–§H): patrón vertical del repo (FormRequest → Controller skinny →
Service → Model → Resource) reusando `BelongsToOperator` (ADR-0003/0016), `HasUuid`, `SoftDeletes` y
auditoría owen-it (ADR-0015). Lo nuevo de SANA-3: (1) **máquina de estados** de Route con `status` no
`fillable` y transiciones por métodos de dominio expuestas como endpoints de acción (ADR-0023);
(2) **dos comandos artisan idempotentes** en el scheduler — `routes:materialize` y `routes:publish-due`
(ADR-0024); (3) catálogo de **permisos `route.*` / `route_template.*` / `pickup_request.*`** nuevos en
`Permissions.php`, asignados al rol Administrativo en `RoleSeeder`. Validaciones de integridad
cross-tenant en los FormRequests (patrón `StoreDriverRequest`) y guarda de publicación que aplica CAA
vigente (ADR-0013) y compatibilidad vehículo↔residuo↔planta.

## Technical Context

**Language/Version**: PHP 8.2+

**Primary Dependencies**: Laravel 12 · `spatie/laravel-permission` (teams mode, `team_id = operator_id`,
ADR-0012) · `owen-it/laravel-auditing` (ADR-0015). Sin dependencias nuevas. El scheduling usa el
**Console Scheduler nativo** de Laravel (no se agrega paquete). *Source:* Constitución Art. I, ADR-0024.

**Storage**: MySQL — DB `sana` (InnoDB + utf8mb4, ADR-0010). `QUEUE_CONNECTION=database`,
`CACHE_STORE=file`. Sin Redis. Nuevas tablas: `route_templates`, `route_template_stops`, `routes`,
`route_stops`, `pickup_requests`.

**Testing**: PHPUnit (`php artisan test`). Obligatorios (Constitución Art. IV): aislamiento multi-tenant,
permisos (401/403), feature tests para todo endpoint que cambia estado (incluidas las transiciones),
unit tests de Services y de los dos comandos (idempotencia + ventana de 24h con `Carbon::setTestNow`).

**Target Platform**: Servidor Linux (backend API REST) + proceso de scheduler (`schedule:run` por cron
en prod; `schedule:work` en local). El frontend Vue 3 vive en `sana-front`.

**Project Type**: web service (backend API). Estructura por bounded context; Services en namespace
`App\Services\Logistica` (Constitución Art. IX — SANA-3 empieza a poblar el dominio Logística).

**Performance Goals**: sin metas de req/s. Listado del día apoyado en índice `(operator_id, scheduled_at)`.

**Constraints**: `status` de Route no editable por CRUD (solo transiciones, ADR-0023); CAA vencido
bloquea la publicación (REGLA-042, Constitución Art. V); comandos idempotentes (re-ejecución sin
duplicados); aislamiento multi-tenant sin excepciones; timestamps UTC renderizados en
`operator.default_timezone`; coordenadas `DECIMAL(10,7)`.

**Scale/Scope**: MVP. Ruta típica 5–20 paradas, ~15 promedio (S16); ~70% agenda fija / ~30% on-demand
(S15); una ruta por chofer por día (S17); jornadas intra-día (S19).

## Constitution Check

*GATE: evaluado pre-diseño y re-evaluado post-diseño (Phase 1). Sin violaciones → sin Complexity Tracking.*

| Artículo | Requisito | Estado | Nota |
|---|---|---|---|
| I — Stack | Laravel 12 / MySQL / queue DB / cache file, sin deps fuera de lista | ✅ PASS | Scheduler nativo de Laravel, no agrega motor ni paquete (ADR-0024) |
| II — Arquitectura | FormRequest → Controller skinny → Service → Model → Resource; auth en la ruta; `DB::transaction` multi-tabla | ✅ PASS | Materialización y publicación van en transacción; transiciones en el Service/Model |
| III — UUIDs offline | dos IDs solo en entidades offline | ✅ PASS (N/A) | Route/RouteStop se generan server-side (`HasUuid`); la PWA los **consume**, no los origina |
| IV — Tests | aislamiento multi-tenant + permisos + estado | ✅ PASS | Comprometidos en quickstart y tasks; tests de transición e idempotencia |
| V — Reglas de negocio | CAA vencido bloquea asignación de Route | ✅ PASS | Guarda de `publish()` aplica CAA Operator+Generador (ADR-0013) |
| VI — Convenciones | inglés en código, español user-facing, permiso por permiso, Pint, UTC, DECIMAL(10,7) | ✅ PASS | Error format `{code, message}`; nunca chequear por nombre de rol |
| VII — Git y PRs | branch `feature/SANA-N-*`, commits con scope | ✅ PASS | Branch correcta; PR a `develop` |
| VIII — Won't Have | sin VRP/OR-Tools, sin GPS continuo | ✅ PASS | Optimización de rutas y asignación automática explícitamente fuera de alcance |
| IX — Agentes V2 | Services en namespaces extraíbles | ✅ PASS | SANA-3 puebla `App\Services\Logistica`; sin dependencia directa a tablas de otro dominio |
| X — SDD | flujo spec-kit | ✅ PASS | Esta es la Phase 1 del flujo |

**Resultado:** sin violaciones. No se requiere Complexity Tracking.

## Project Structure

### Documentation (this feature)

```text
.specify/specs/003-rutas-planificacion/
├── plan.md              # Este archivo (Phase 1)
├── research.md          # Phase 0 — decisiones consolidadas (ADR-0023/0024 + supuestos)
├── spec.md              # Spec de la feature
├── data-model.md        # Phase 1 — entidades SANA-3 reconciliadas
├── quickstart.md        # Phase 1 — setup + flujo de validación end-to-end
├── checklists/
│   └── requirements.md  # Checklist de calidad del spec
└── contracts/           # Phase 1 — contratos REST por bounded context (Markdown)
    ├── README.md
    ├── routes.md
    ├── route-templates.md
    └── pickup-requests.md
```

### Source Code (repository root)

```text
app/
├── Http/
│   ├── Controllers/Api/
│   │   └── Logistica/
│   │       ├── RoutesController.php          # index/show/store/update + publish/start/complete/close
│   │       ├── RouteStopsController.php       # paradas de la ruta (mientras draft)
│   │       ├── RouteTemplatesController.php   # CRUD + stops + activate/deactivate
│   │       └── PickupRequestsController.php    # index/store/assign/cancel
│   ├── Requests/Logistica/                    # Store/Update/Publish/Assign FormRequests (+ guardas cross-tenant)
│   └── Resources/                             # RouteResource/RouteDetailResource, RouteTemplate*, PickupRequest*
├── Services/
│   └── Logistica/
│       ├── RouteService.php                   # crear/editar/transiciones (guardas)
│       ├── RouteMaterializationService.php    # materializar desde templates (idempotente)
│       ├── RouteTemplateService.php
│       └── PickupRequestService.php
├── Models/
│   ├── RouteTemplate.php  RouteTemplateStop.php
│   ├── Route.php          RouteStop.php        # Route con métodos publish()/start()/complete()/close()
│   └── PickupRequest.php
├── Console/Commands/
│   ├── RoutesMaterializeCommand.php           # routes:materialize  (schedule diario)
│   └── RoutesPublishDueCommand.php            # routes:publish-due  (schedule horario)
└── Auth/
    └── Permissions.php                        # + route.*, route_template.*, pickup_request.*

database/
├── migrations/   # create_route_templates / _stops / routes / route_stops / pickup_requests
└── seeders/      # RoleSeeder (asigna route.* a Administrativo); factories en tests

routes/
└── api.php       # bloque Logística: rutas con can:route.* etc.

tests/
├── Feature/      # Routes CRUD + transiciones, materialize/publish-due, multi-tenant, permisos
└── Unit/         # RouteService (guardas), RouteMaterializationService (idempotencia)
```

**Structure Decision**: backend API modular por bounded context; el dominio **Logística** (rutas) se
inaugura en `App\Services\Logistica` (Constitución Art. IX). Multi-tenant transversal vía
`BelongsToOperator` + `ResolveOperator` (ADR-0003). La máquina de estados vive en el modelo `Route`
(ADR-0023); los automatismos en `app/Console/Commands` + scheduler (ADR-0024).

## Complexity Tracking

> Sin violaciones de constitución. Tabla no aplica.

| Violation | Why Needed | Simpler Alternative Rejected Because |
|-----------|------------|-------------------------------------|
| — | — | — |
