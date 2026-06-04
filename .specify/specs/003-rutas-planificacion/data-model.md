# Data Model — SANA-3 Planificación de rutas (Phase 1)

Reconciliado con el patrón real del repo (ADR-0016 `BelongsToOperator`, `HasUuid`, `SoftDeletes`,
ADR-0015 auditoría) y con ADR-0023 (máquina de estados) y ADR-0024 (lock window + materialización).
Detalle de diseño y rationale en `docs/01-disenar/data-model-sana-3.md`.

**Convenciones**: `id` bigint interno + `uuid char(36) unique` (API); `operator_id` en toda entidad de
dominio (multi-tenant); timestamps UTC; coordenadas `DECIMAL(10,7)`; soft delete donde se indica;
auditable = owen-it. Motor InnoDB + utf8mb4 (ADR-0010).

---

## route_templates

Plantilla recurrente de ruta. Genera Routes vía `routes:materialize`. ~70% del volumen (S15).

| Campo | Tipo | Req | Default | Notas |
|---|---|---|---|---|
| id | bigint PK | — | — | |
| uuid | char(36) unique | sí | auto | `HasUuid` |
| operator_id | FK operators (cascade) | sí | contexto | `BelongsToOperator` (hijo directo) |
| plant_id | FK plants | sí | — | destino fijo de las rutas generadas (S28) |
| name | string | sí | — | "Ruta Norte Lunes" |
| recurrence | json | sí | — | `{ "freq":"weekly", "days_of_week":[1,3,5] }` — solo weekly en MVP (S35) |
| active | boolean | no | true | desactivar pausa la materialización |
| timestamps / soft delete / auditable | | | | |

- **Relaciones**: `belongsTo` Operator, Plant; `hasMany` RouteTemplateStop, Route.
- **Reglas**: `plant_id` del mismo operador (cross-tenant). Editar el template no afecta Routes ya
  materializadas.
- **Índices**: `idx (operator_id)`.

## route_template_stops

Parada de la plantilla (entidad transitiva).

| Campo | Tipo | Req | Default | Notas |
|---|---|---|---|---|
| id | bigint PK | — | — | |
| uuid | char(36) unique | sí | auto | |
| operator_id | FK operators | sí | del padre | denormalizado, `tenantParentRelation('template')` |
| template_id | FK route_templates (cascade) | sí | — | padre |
| sucursal_id | FK generator_sucursales | sí | — | parada |
| sequence_order | tinyint unsigned | sí | — | orden de visita |
| estimated_duration_min | smallint unsigned | no | null | |
| timestamps / soft delete | | | | |

- **Relaciones**: `belongsTo` RouteTemplate, GeneratorSucursal.
- **Reglas**: `sucursal_id` del mismo operador. `operator_id` heredado del template (autoritativo).
- **Índices**: `unique (template_id, sequence_order)`.

## routes

Ruta concreta de una fecha. Ciclo de vida ADR-0023.

| Campo | Tipo | Req | Default | Notas |
|---|---|---|---|---|
| id | bigint PK | — | — | |
| uuid | char(36) unique | sí | auto | server-side (no offline) |
| operator_id | FK operators (cascade) | sí | contexto | `BelongsToOperator` |
| plant_id | FK plants | sí | — | destino, fijo en ejecución (S28) |
| template_id | FK route_templates | no | null | origen; null = ad-hoc |
| driver_id | FK drivers | no | null | asignado manualmente (S34) |
| vehicle_id | FK vehicles | no | null | asignado manualmente (S34) |
| scheduled_at | date | sí | — | fecha de ejecución |
| status | enum(draft,published,in_progress,completed,closed) | sí | `draft` | **no `fillable`** (ADR-0023) |
| published_at | timestamp | no | null | sella el lock (24h) |
| started_at | timestamp | no | null | inicio de turno (SANA-4) |
| completed_at | timestamp | no | null | última parada (SANA-4) |
| closed_at | timestamp | no | null | cierre administrativo |
| notes | text | no | null | |
| timestamps / soft delete / auditable | | | | |

- **Relaciones**: `belongsTo` Operator/Plant/RouteTemplate/Driver/Vehicle; `hasMany` RouteStop;
  `hasMany` PickupRequest (vía `assigned_route_id`); `hasMany` Pickup (SANA-4).
- **Estados / transiciones (ADR-0023)**: `draft → published → in_progress → completed → closed`, única
  dirección. Métodos de dominio con guardas; `status` fuera de `$fillable`.
- **Guarda de `publish()`**: ≥1 parada · chofer y vehículo asignados · CAA vigente Operator+Generadores
  (ADR-0013) · compatibilidad vehículo↔residuo↔planta (S20). Falla → 422, queda en `draft`.
- **Inmutabilidad**: con `status != draft` no se editan paradas, chofer ni vehículo.
- **Índices**: `idx (operator_id, scheduled_at)` (listado del día); `unique (template_id, scheduled_at)`
  (idempotencia de materialización; NULL múltiple permitido para ad-hoc).

## route_stops

Parada de la Route concreta (congelada al materializar). Entidad nueva (no estaba en el heredado). Es
lo que consume la PWA del Recolector (SANA-4, F1).

| Campo | Tipo | Req | Default | Notas |
|---|---|---|---|---|
| id | bigint PK | — | — | |
| uuid | char(36) unique | sí | auto | clave de sync para la PWA |
| operator_id | FK operators | sí | del padre | denormalizado, `tenantParentRelation('route')` |
| route_id | FK routes (cascade) | sí | — | padre |
| sucursal_id | FK generator_sucursales | sí | — | parada |
| sequence_order | tinyint unsigned | sí | — | reordenable mientras `draft` |
| estimated_duration_min | smallint unsigned | no | null | |
| timestamps / soft delete | | | | |

- **Relaciones**: `belongsTo` Route, GeneratorSucursal.
- **Reglas**: `sucursal_id` del mismo operador. Solo editable con la Route en `draft`.
- **Índices**: `unique (route_id, sequence_order)`.
- **Tipos de residuo esperados por parada** (P60, Opción A): son un atributo de la **Sucursal**
  (`residue_types` por sucursal). NO se modela en SANA-3; el pivote `sucursal_residue_type` y la
  validación por parada se agregan antes de SANA-4 (research §I, supuesto S36).

## pickup_requests

Solicitud de recolección bajo demanda. ~30% del volumen (S15).

| Campo | Tipo | Req | Default | Notas |
|---|---|---|---|---|
| id | bigint PK | — | — | |
| uuid | char(36) unique | sí | auto | |
| operator_id | FK operators (cascade) | sí | contexto | `BelongsToOperator` |
| sucursal_id | FK generator_sucursales | sí | — | dónde se solicita |
| urgency | enum(normal,urgent) | sí | normal | prioridad |
| preferred_window | string | no | null | "14-17" |
| notes | text | no | null | |
| status | enum(pending,assigned,cancelled) | sí | pending | ciclo de vida |
| assigned_route_id | FK routes | no | null | Route asignada |
| timestamps / soft delete / auditable | | | | |

- **Relaciones**: `belongsTo` Operator, GeneratorSucursal, Route (vía `assigned_route_id`).
- **Reglas**: `sucursal_id` y `assigned_route_id` del mismo operador. `pending → assigned` al asignar;
  `→ cancelled` desde pending o assigned.
- **Índices**: `idx (operator_id, status)`.

---

## Permisos nuevos (Spatie) — research §G

| Permiso | Rol |
|---|---|
| `route.view`, `route.create`, `route.update`, `route.publish`, `route.close`, `route.delete` | Administrativo |
| `route_template.view`, `route_template.create`, `route_template.update`, `route_template.delete` | Administrativo |
| `pickup_request.view`, `pickup_request.create`, `pickup_request.assign`, `pickup_request.cancel` | Administrativo |
| `route.view_own` (existente) | Recolector (vista PWA, SANA-4) |

## Diagrama de relaciones (ASCII)

```
operators
   ├── route_templates ──< route_template_stops >── generator_sucursales
   │        └──(routes:materialize, idempotente)──> routes
   ├── routes ──< route_stops >── generator_sucursales
   │     ├── driver_id → drivers   ├── vehicle_id → vehicles   └── plant_id → plants
   └── pickup_requests >── generator_sucursales
            └── assigned_route_id → routes
```
