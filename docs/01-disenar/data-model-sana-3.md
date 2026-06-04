# Modelo de datos — SANA-3 (Planificación de rutas) · BORRADOR

- **Estado:** Borrador de diseño. Alimenta `/speckit-specify` de SANA-3; aún no es contrato cerrado.
- **Fecha:** 2026-06-04
- **Alcance:** `route_templates`, `route_template_stops`, `routes`, `route_stops`, `pickup_requests`.
- **Reconcilia** la sección "Rutas" del `data-model.md` heredado (foto de discovery) con el patrón
  real del repo (ADR-0016 `BelongsToOperator`, `HasUuid`, `SoftDeletes`, ADR-0015 auditoría) y con
  las decisiones SANA-3 (ADR-0023 máquina de estados, ADR-0024 lock window y materialización).

**Convenciones** (heredadas de `data-model.md`): `id` bigint interno + `uuid char(36) unique`
para API; `operator_id` en toda entidad de dominio; timestamps UTC en DB; coordenadas
`DECIMAL(10,7)`; soft delete donde se indica; `auditable` = owen-it.

---

## Cambios respecto del modelo heredado

| # | Cambio | Motivo |
|---|---|---|
| 1 | Se agrega la entidad **`route_stops`** (paradas de la ruta concreta) | El heredado solo tenía `route_template_stops`. Una ruta ad-hoc (sin template) y la PWA del Recolector (F1, SANA-4) necesitan paradas **propias de la Route**, no del template. Las paradas se *congelan* al materializar. |
| 2 | `route_template_stops` y `route_stops` llevan `operator_id` **denormalizado** + tenant transitivo | Patrón del repo para entidades hijas (igual que `generator_sucursales` / `generator_responsibles`, ADR-0016). |
| 3 | `routes.status` deja de ser editable por CRUD | ADR-0023: gobernado por métodos de transición, no `fillable`. |
| 4 | Unique `(template_id, scheduled_at)` en `routes` | ADR-0024: idempotencia de la materialización. |
| 5 | Soft delete + auditable explícitos en las 5 entidades | Coherencia con REGLA-031 y ADR-0015. |

---

## route_templates

**Descripción.** Plantilla recurrente de ruta (glosario: *RouteTemplate*). Genera Routes concretas
periódicamente vía `routes:materialize` (ADR-0024). Cubre ~70% del volumen (S15).

| Campo | Tipo | Req | Default | Notas |
|---|---|---|---|---|
| id | bigint PK | — | — | interno |
| uuid | char(36) unique | sí | auto | API (`HasUuid`) |
| operator_id | FK operators | sí | contexto | `BelongsToOperator` (hijo directo) |
| plant_id | FK plants | sí | — | destino fijo de las rutas generadas (S28) |
| name | string | sí | — | "Ruta Norte Lunes" |
| recurrence | json | sí | — | `{ "freq": "weekly", "days_of_week": [1,3,5] }` — solo `weekly` en MVP (S35) |
| active | boolean | no | true | desactivar pausa la materialización |
| timestamps | | | | |
| soft delete | deleted_at | | | |
| auditable | | | | |

**Relaciones.** `belongsTo` Operator, `belongsTo` Plant. `hasMany` RouteTemplateStop. `hasMany`
Route (vía `template_id`).

**Reglas de negocio.**
- `plant_id` debe pertenecer al mismo operador (validación cross-tenant en el Form Request, patrón
  `StoreDriverRequest`).
- Editar el template **no** afecta Routes ya materializadas (las paradas se congelaron — ver
  `route_stops`).

**Notas de implementación.** `extends BaseAuditableModel`; traits `BelongsToOperator`, `HasUuid`,
`SoftDeletes`. `recurrence` con cast `array`.

---

## route_template_stops

**Descripción.** Parada de una plantilla, apuntando a una Sucursal, con orden de visita (glosario:
*RouteTemplateStop*). La Route visita Sucursales, no Generadores.

| Campo | Tipo | Req | Default | Notas |
|---|---|---|---|---|
| id | bigint PK | — | — | |
| uuid | char(36) unique | sí | auto | API |
| operator_id | FK operators | sí | del padre | **denormalizado**, tenant transitivo vía `template` |
| template_id | FK route_templates | sí | — | padre |
| sucursal_id | FK generator_sucursales | sí | — | parada |
| sequence_order | tinyint unsigned | sí | — | orden de visita (1, 2, 3…) |
| estimated_duration_min | smallint unsigned | no | null | tiempo esperado en parada |
| timestamps | | | | |
| soft delete | deleted_at | | | |

**Relaciones.** `belongsTo` RouteTemplate, `belongsTo` GeneratorSucursal.

**Reglas de negocio.**
- `sucursal_id` debe pertenecer al mismo operador (cross-tenant).
- `operator_id` se hereda del template (`tenantParentRelation('template')`, ADR-0016) — autoritativo,
  con guarda anti-mismatch.
- Unique sugerido `(template_id, sequence_order)` para evitar dos paradas con el mismo orden.

**Notas de implementación.** `tenantParentRelation(): 'template'`. Auditable según convención
(diferible si se considera ruido).

---

## routes

**Descripción.** Hoja de ruta concreta de un día (glosario: *Route*). Materializada de un template o
creada ad-hoc. Ciclo de vida gobernado por ADR-0023.

| Campo | Tipo | Req | Default | Notas |
|---|---|---|---|---|
| id | bigint PK | — | — | |
| uuid | char(36) unique | sí | auto | API. Generado en server (no cliente — ADR-0007 aplica a entidades offline) |
| operator_id | FK operators | sí | contexto | `BelongsToOperator` |
| plant_id | FK plants | sí | — | destino, fijo durante la ejecución (S28) |
| template_id | FK route_templates | no | null | origen; null = ad-hoc |
| driver_id | FK drivers | no | null | asignado por Admin **manualmente** (S34) |
| vehicle_id | FK vehicles | no | null | asignado por Admin manualmente (S34) |
| scheduled_at | date | sí | — | fecha de ejecución |
| status | enum: draft, published, in_progress, completed, closed | sí | `draft` | **no `fillable`** — ADR-0023 |
| published_at | timestamp | no | null | sella el lock (24h, ADR-0024) |
| started_at | timestamp | no | null | inicio de turno (SANA-4) |
| completed_at | timestamp | no | null | última parada cerrada (SANA-4) |
| closed_at | timestamp | no | null | cierre administrativo |
| notes | text | no | null | |
| timestamps | | | | |
| soft delete | deleted_at | | | |
| auditable | | | | |

**Índices.**
- `idx_routes_operator_date (operator_id, scheduled_at)` — listado del día (crítico).
- `unique (template_id, scheduled_at)` — idempotencia de materialización (ADR-0024). MySQL permite
  múltiples `NULL` en `template_id`, así que las rutas ad-hoc no chocan.

**Relaciones.** `belongsTo` Operator/Plant/RouteTemplate/Driver/Vehicle. `hasMany` RouteStop.
`hasMany` Pickup (SANA-4). `hasMany` PickupRequest asignados (vía `assigned_route_id`).

**Reglas de negocio.**
- Se crea siempre en `draft`.
- Transiciones (ADR-0023): `draft→published→in_progress→completed→closed`, única dirección.
- **Guarda de `publish()`** (manual o por job): CAA vigente de Operator y de cada Generador de las
  paradas (ADR-0013, REGLA-042); `driver_id` y `vehicle_id` asignados (S34); compatibilidad
  vehículo↔residuo↔planta (S20, S28). Si falla, queda en `draft` y se marca para alerta del Admin
  (ADR-0024). No se fuerza el publish.
- `driver_id`/`vehicle_id`/`plant_id` deben ser del mismo operador (cross-tenant en Form Request).
- Inmutabilidad: con `status != draft` no se editan paradas, chofer ni vehículo (desbloqueo P27,
  diferido).

**Notas de implementación.** Métodos de dominio `publish()`, `start()`, `complete()`, `close()` con
guardas. `status` fuera de `$fillable`. `extends BaseAuditableModel`; `BelongsToOperator`, `HasUuid`,
`SoftDeletes`. Casts de timestamps a `datetime`.

---

## route_stops

**Descripción.** Parada de una Route concreta. **Entidad nueva** (no estaba en el heredado). Al
materializar desde un template se copian sus `route_template_stops`; en rutas ad-hoc se crean
directo. Es lo que consume la PWA del Recolector en F1 (SANA-4).

| Campo | Tipo | Req | Default | Notas |
|---|---|---|---|---|
| id | bigint PK | — | — | |
| uuid | char(36) unique | sí | auto | API; clave de sync para la PWA |
| operator_id | FK operators | sí | del padre | denormalizado, transitivo vía `route` |
| route_id | FK routes | sí | — | padre |
| sucursal_id | FK generator_sucursales | sí | — | parada |
| sequence_order | tinyint unsigned | sí | — | orden de visita; el Admin puede reordenar mientras `draft` |
| estimated_duration_min | smallint unsigned | no | null | |
| timestamps | | | | |
| soft delete | deleted_at | | | |

**Relaciones.** `belongsTo` Route, `belongsTo` GeneratorSucursal. (En SANA-4, `hasOne`/`hasMany`
Pickup según el modelo del agregado.)

**Reglas de negocio.**
- `sucursal_id` del mismo operador (cross-tenant).
- `operator_id` heredado de la Route (`tenantParentRelation('route')`).
- Solo editable mientras la Route esté en `draft`.
- Unique sugerido `(route_id, sequence_order)`.

**GAP a resolver (supuesto a documentar).** Los "tipos de residuo esperados" por parada que pide el
flujo SANA-4 (F1) salen, según el flujo, **del contrato del Generador** — pero `contracts` es
**SANA-6**, todavía no existe. Decisión pendiente: en SANA-3/4 ¿se derivan de los `residue_types`
habilitados del Generador/Sucursal, o se omiten hasta SANA-6? **No resolver acá**; abrir supuesto
antes de implementar.

---

## pickup_requests

**Descripción.** Solicitud de recolección bajo demanda (glosario: *PickupRequest*). ~30% del volumen
(S15). El Admin la asigna a una Route existente o crea una ad-hoc.

| Campo | Tipo | Req | Default | Notas |
|---|---|---|---|---|
| id | bigint PK | — | — | |
| uuid | char(36) unique | sí | auto | API |
| operator_id | FK operators | sí | contexto | `BelongsToOperator` |
| sucursal_id | FK generator_sucursales | sí | — | dónde se solicita |
| urgency | enum: normal, urgent | sí | normal | prioridad |
| preferred_window | string | no | null | "14-17" |
| notes | text | no | null | |
| status | enum: pending, assigned, cancelled | sí | pending | ciclo de vida |
| assigned_route_id | FK routes | no | null | Route a la que se asignó |
| timestamps | | | | |
| soft delete | deleted_at | | | |
| auditable | | | | |

**Relaciones.** `belongsTo` Operator/GeneratorSucursal. `belongsTo` Route (vía `assigned_route_id`).

**Reglas de negocio.**
- `sucursal_id` y `assigned_route_id` del mismo operador (cross-tenant).
- `pending → assigned` al asignarse a una Route; `assigned_route_id` se setea junto con el cambio.
- `→ cancelled` desde `pending` o `assigned`.
- Solicitudes dentro de la ventana de 24h (P26/P28, diferidas): no se modela el flujo de excepción
  en el MVP.

---

## Diagrama de relaciones (ASCII)

```
operators
   │
   ├── route_templates ──< route_template_stops >── generator_sucursales
   │        │
   │        └──(materializa: routes:materialize)
   │                 │
   ├── routes <───────┘        routes ──< route_stops >── generator_sucursales
   │   │  ├── driver_id  → drivers
   │   │  ├── vehicle_id → vehicles
   │   │  └── plant_id   → plants
   │   │
   ├── pickup_requests >── generator_sucursales
   │        └── assigned_route_id → routes
   │
   (SANA-4) routes/route_stops ──< pickups …
```

---

## Dependencias y diferidos

- **Depende de SANA-1/2:** operators, plants, drivers, vehicles, generator_sucursales,
  residue_types y los pivotes `vehicle_residue_type` / `plant_residue_type` (compatibilidad).
- **Habilita:** SANA-4 (la PWA descarga `routes` + `route_stops`), SANA-5/6/7.
- **Diferido (no modelar en MVP):** desbloqueo de ruta publicada (P27), urgencias dentro de 24h
  (P26/P28), planificación tardía (P24), recurrencia ≠ semanal (P21/S35), estado `cancelled` de
  Route, derivación de tipos de residuo esperados por parada (gap `contracts` / SANA-6).
- **Preguntas que conviene cerrar antes de codear:** P21 (frecuencia), P23 (horario del lock), P25
  (asignación manual vs. sugerida) — hoy cubiertas por S34/S35 provisorios.

## Referencias

- `docs/01-disenar/data-model.md` (modelo heredado, sección Rutas).
- ADR-0023 (máquina de estados de Route), ADR-0024 (lock window + materialización), ADR-0013 (CAA),
  ADR-0016 (precedencia operator_id), ADR-0015 (auditoría), ADR-0007 (UUIDs cliente).
- Glosario (`docs/00-descubrir/glosario.md`): Route, RouteTemplate, RouteTemplateStop, PickupRequest,
  Sucursal, CAA.
- Supuestos S15, S16, S17, S19, S20, S28, S34, S35.
- Flujo `docs/01-disenar/flujos/sana-4-pwa-recolector.md` (consumo de Route en F1).
