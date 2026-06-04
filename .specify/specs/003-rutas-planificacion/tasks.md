---
description: "Task list — SANA-3 Planificación de rutas"
---

# Tasks: SANA-3 Planificación de rutas

**Input**: Design documents from `.specify/specs/003-rutas-planificacion/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/

**Tests**: OBLIGATORIOS por Constitución Art. IV (no hay QA externo). Cada endpoint que cambia estado
lleva feature test; cada Service y comando lleva unit test; aislamiento multi-tenant y permisos (401/403)
en cada historia.

**Organization**: tareas agrupadas por user story (US1–US4). El dominio es **Logística**
(`App\Services\Logistica`, Constitución Art. IX).

## Format: `[ID] [P?] [Story] Description`

- **[P]**: puede correr en paralelo (archivo distinto, sin dependencia pendiente)
- **[Story]**: US1/US2/US3/US4 (mapea a las historias de spec.md)
- Rutas de archivo exactas en cada tarea

---

## Phase 1: Setup (Shared Infrastructure)

- [x] T001 Crear estructura de carpetas del dominio Logística: `app/Http/Controllers/Api/Logistica/`, `app/Http/Requests/Logistica/`, `app/Services/Logistica/`, `app/Console/Commands/`, `tests/Feature/Logistica/`, `tests/Unit/Logistica/` (per plan.md)

---

## Phase 2: Foundational (Blocking Prerequisites)

**⚠️ CRITICAL**: Ninguna user story puede empezar hasta completar esta fase. El esquema de DB y los
permisos son infraestructura compartida (FKs interdependientes entre las 5 tablas).

- [x] T002 Agregar constantes `route.*` (view, create, update, publish, close, delete), `route_template.*` (view, create, update, delete) y `pickup_request.*` (view, create, assign, cancel) en `app/Auth/Permissions.php` (research §G)
- [x] T003 Asignar los permisos nuevos al rol `Administrativo` en `database/seeders/RoleSeeder.php` (depende T002); documentar `php artisan permission:cache-reset`
- [x] T004 Migración `create_route_templates_table` (uuid, operator_id FK, plant_id FK, name, recurrence json, active, timestamps, softDeletes) en `database/migrations/`
- [x] T005 Migración `create_route_template_stops_table` (uuid, operator_id, template_id FK cascade, sucursal_id FK, sequence_order, estimated_duration_min, unique(template_id, sequence_order)) (depende T004)
- [x] T006 Migración `create_routes_table` (uuid, operator_id FK, plant_id FK, template_id FK nullable, driver_id FK nullable, vehicle_id FK nullable, scheduled_at, status enum default draft, published_at/started_at/completed_at/closed_at, notes, timestamps, softDeletes; idx(operator_id, scheduled_at); unique(template_id, scheduled_at)) (depende T004)
- [x] T007 Migración `create_route_stops_table` (uuid, operator_id, route_id FK cascade, sucursal_id FK, sequence_order, estimated_duration_min, unique(route_id, sequence_order)) (depende T006)
- [x] T008 Migración `create_pickup_requests_table` (uuid, operator_id FK, sucursal_id FK, urgency enum, preferred_window, notes, status enum default pending, assigned_route_id FK nullable, idx(operator_id, status), timestamps, softDeletes) (depende T006)
- [x] T009 [P] Modelos `RouteTemplate` y `RouteTemplateStop` en `app/Models/` (extends BaseAuditableModel; BelongsToOperator + HasUuid + SoftDeletes; cast `recurrence`→array; `RouteTemplateStop::tenantParentRelation()` → `'template'`; relaciones)
- [x] T010 [P] Modelos `Route` y `RouteStop` en `app/Models/` (traits; `status` FUERA de `$fillable` — ADR-0023; casts de timestamps; relaciones driver/vehicle/plant/template/stops; `RouteStop::tenantParentRelation()` → `'route'`)
- [x] T011 [P] Modelo `PickupRequest` en `app/Models/PickupRequest.php` (traits; relación `assignedRoute`)
- [x] T012 [P] Factories `RouteTemplateFactory`, `RouteTemplateStopFactory`, `RouteFactory`, `RouteStopFactory`, `PickupRequestFactory` en `database/factories/` (para tests)

**Checkpoint**: esquema migrado, modelos y permisos listos — las user stories pueden comenzar.

---

## Phase 3: User Story 1 — Planificar y publicar la ruta del día (Priority: P1) 🎯 MVP

**Goal**: el Administrativo crea una ruta ad-hoc con paradas, asigna chofer/vehículo y la publica con
las guardas regulatorias; queda disponible para el chofer.

**Independent Test**: crear ruta con paradas → asignar chofer/vehículo válidos → `POST /publish` →
`status: published`; verificar rechazos (sin asignación, CAA vencido, incompatibilidad, locked).

### Tests for User Story 1 ⚠️

- [x] T013 [P] [US1] Feature test CRUD de rutas + aislamiento multi-tenant + permisos (401/403) en `tests/Feature/Logistica/RoutesCrudTest.php`
- [x] T014 [P] [US1] Feature test de `POST /routes/{uuid}/publish` cubriendo guarda completa (no_stops, missing_assignment, caa_expired, incompatible_residue, invalid_state) y `POST /close` en `tests/Feature/Logistica/RoutePublishTest.php`
- [x] T015 [P] [US1] Unit test de transiciones y guardas de `RouteService` en `tests/Unit/Logistica/RouteServiceTest.php`

### Implementation for User Story 1

- [x] T016 [US1] `StoreRouteRequest` y `UpdateRouteRequest` con `Closure` cross-tenant (plant/driver/vehicle/sucursal del operador activo) y bloqueo si `status != draft` en `app/Http/Requests/Logistica/`
- [x] T017 [US1] `PutRouteStopsRequest` (sync de paradas, sucursal del operador, sequence_order único) en `app/Http/Requests/Logistica/PutRouteStopsRequest.php`
- [x] T018 [P] [US1] `RouteResource` (index) y `RouteDetailResource` (detalle con `stops`) en `app/Http/Resources/`
- [x] T019 [US1] Métodos de dominio `publish()/start()/complete()/close()` con guardas (CAA ADR-0013, compatibilidad vehículo↔residuo↔planta S20, asignación, paradas) en `app/Models/Route.php` (depende T010)
- [x] T020 [US1] `RouteService` (create/update/delete/syncStops + invocación de transiciones, en `DB::transaction`) en `app/Services/Logistica/RouteService.php` (depende T019, T016)
- [x] T021 [US1] `RoutesController` (index/show/store/update/destroy/publish/close) en `app/Http/Controllers/Api/Logistica/RoutesController.php` (depende T020, T018)
- [x] T022 [US1] `RouteStopsController` (`PUT /routes/{uuid}/stops`) en `app/Http/Controllers/Api/Logistica/RouteStopsController.php` (depende T020)
- [x] T023 [US1] Registrar rutas en `routes/api.php` (bloque Logística) con `can:route.view|create|update|delete|publish|close` (depende T021, T022)

**Checkpoint**: US1 funcional y testeable de forma independiente — MVP demo-able.

---

## Phase 4: User Story 2 — Plantillas recurrentes que materializan rutas (Priority: P2)

**Goal**: definir plantillas semanales con paradas; un comando idempotente genera las rutas en borrador.

**Independent Test**: crear plantilla activa → `php artisan routes:materialize` → existen rutas draft por
fecha con paradas copiadas; re-correr → sin duplicados; desactivar → no genera.

### Tests for User Story 2 ⚠️

- [x] T024 [P] [US2] Feature test CRUD de plantillas + stops + multi-tenant + permisos en `tests/Feature/Logistica/RouteTemplatesCrudTest.php`
- [x] T025 [P] [US2] Unit test de `RouteMaterializationService`: idempotencia (unique template_id+scheduled_at), recurrencia semanal, plantilla inactiva no genera, copia de paradas en `tests/Unit/Logistica/RouteMaterializationServiceTest.php`
- [x] T026 [P] [US2] Feature test del comando `routes:materialize` (con `Carbon::setTestNow`) en `tests/Feature/Logistica/RoutesMaterializeCommandTest.php`

### Implementation for User Story 2

- [x] T027 [US2] `StoreRouteTemplateRequest`, `UpdateRouteTemplateRequest`, `PutRouteTemplateStopsRequest` (cross-tenant + validación de `recurrence` freq=weekly y days_of_week 0-6) en `app/Http/Requests/Logistica/`
- [x] T028 [P] [US2] `RouteTemplateResource` y `RouteTemplateDetailResource` en `app/Http/Resources/`
- [x] T029 [US2] `RouteTemplateService` (CRUD + syncStops, en `DB::transaction`) en `app/Services/Logistica/RouteTemplateService.php` (depende T009, T027)
- [x] T030 [US2] `RouteTemplatesController` + registro de rutas en `routes/api.php` con `can:route_template.*` (depende T029, T028)
- [x] T031 [US2] `RouteMaterializationService` (genera Routes draft desde plantillas activas dentro del horizonte, copia paradas a `route_stops`, idempotente) en `app/Services/Logistica/RouteMaterializationService.php` (depende T010, T009)
- [x] T032 [US2] `RoutesMaterializeCommand` (`routes:materialize`) en `app/Console/Commands/RoutesMaterializeCommand.php` + agendarlo diario en `routes/console.php` (depende T031)

**Checkpoint**: US1 + US2 funcionan de forma independiente.

---

## Phase 5: User Story 3 — Bloqueo automático 24h (lock window) (Priority: P2)

**Goal**: un comando programado publica las rutas draft que entran en la ventana de 24h y deja en draft
(señaladas) las que no cumplen la guarda.

**Independent Test**: rutas draft con distintas fechas → `php artisan routes:publish-due` → solo las
dentro de 24h y aptas pasan a published; las inaptas quedan draft; re-correr no re-publica.

### Tests for User Story 3 ⚠️

- [x] T033 [P] [US3] Feature test del comando `routes:publish-due`: ventana de 24h, idempotencia, rutas inaptas permanecen draft (con `Carbon::setTestNow`) en `tests/Feature/Logistica/RoutesPublishDueCommandTest.php`

### Implementation for User Story 3

- [x] T034 [US3] `RoutesPublishDueCommand` (`routes:publish-due`) que invoca la guarda/transición `publish()` y, si falla, deja la ruta en draft señalada — en `app/Console/Commands/RoutesPublishDueCommand.php` + agendarlo horario en `routes/console.php` (depende T019 de US1)

**Checkpoint**: la planificación cierra sola; US1–US3 operativas.

---

## Phase 6: User Story 4 — Solicitudes bajo demanda (Priority: P3)

**Goal**: registrar solicitudes de recolección y asignarlas/cancelarlas.

**Independent Test**: crear solicitud pending → asignar a una ruta del operador → `assigned`; cancelar →
`cancelled`; rechazos cross-tenant y de estado inválido.

### Tests for User Story 4 ⚠️

- [x] T035 [P] [US4] Feature test de pickup-requests (create/assign/cancel) + multi-tenant + permisos + estados inválidos en `tests/Feature/Logistica/PickupRequestsTest.php`

### Implementation for User Story 4

- [x] T036 [US4] `StorePickupRequestRequest` y `AssignPickupRequestRequest` (cross-tenant: sucursal y route del operador) en `app/Http/Requests/Logistica/`
- [x] T037 [P] [US4] `PickupRequestResource` en `app/Http/Resources/PickupRequestResource.php`
- [x] T038 [US4] `PickupRequestService` (create + transiciones assign/cancel con validación de estado) en `app/Services/Logistica/PickupRequestService.php` (depende T011, T036)
- [x] T039 [US4] `PickupRequestsController` (index/store/assign/cancel) + registro de rutas en `routes/api.php` con `can:pickup_request.*` (depende T038, T037)

**Checkpoint**: las 4 historias operativas e independientes.

---

## Phase 7: Polish & Cross-Cutting Concerns

- [x] T040 [P] Correr `./vendor/bin/pint` y corregir estilo
- [x] T041 [P] Verificar registro de auditoría (owen-it) en las transiciones de Route (test de aserción sobre `audits`)
- [~] T042 (N/A: la API se documenta en contracts/*.md, sin anotaciones OpenAPI) Regenerar documentación OpenAPI: `php artisan l5-swagger:generate` (si se usan anotaciones)
- [x] T043 Ejecutar la validación end-to-end de `quickstart.md` (incluida la tabla de casos de error)

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: sin dependencias.
- **Foundational (Phase 2)**: depende de Setup. **Bloquea todas las historias** (esquema + permisos + modelos compartidos).
- **US1 (Phase 3)**: depende de Foundational. Sin dependencia de otras historias.
- **US2 (Phase 4)**: depende de Foundational. Independiente de US1 (la materialización produce rutas draft sin tocar la publicación).
- **US3 (Phase 5)**: depende de Foundational **y de T019 (publish() de US1)** — es la capa de automatización sobre la transición de US1.
- **US4 (Phase 6)**: depende de Foundational. Independiente (usa rutas creadas por factory en tests).
- **Polish (Phase 7)**: depende de las historias deseadas completas.

### Within Each User Story

- Tests primero (deben fallar antes de implementar — Constitución Art. IV).
- FormRequests/Resources → modelo/transiciones → Service → Controller → rutas.

### Parallel Opportunities

- Foundational: T009, T010, T011, T012 en paralelo (archivos distintos), tras las migraciones T004–T008.
- US1: T013, T014, T015 (tests) en paralelo; T018 en paralelo con T016/T017.
- US2: T024, T025, T026 (tests) en paralelo; T028 en paralelo con T027.
- Una vez completada la fase Foundational, US1, US2 y US4 pueden encararse en paralelo por distintas personas; US3 espera a T019.

---

## Parallel Example: User Story 1

```bash
# Tests de US1 juntos:
Task: "Feature test CRUD de rutas en tests/Feature/Logistica/RoutesCrudTest.php"
Task: "Feature test publish en tests/Feature/Logistica/RoutePublishTest.php"
Task: "Unit test RouteService en tests/Unit/Logistica/RouteServiceTest.php"

# Recursos en paralelo con los FormRequests:
Task: "RouteResource + RouteDetailResource en app/Http/Resources/"
```

---

## Implementation Strategy

### MVP First (solo US1)

1. Phase 1 (Setup) → 2. Phase 2 (Foundational, CRÍTICA) → 3. Phase 3 (US1).
4. **STOP y VALIDAR**: probar US1 de punta a punta (crear, asignar, publicar, guardas).
5. Demo: rutas manuales publicables = MVP demo-able.

### Incremental Delivery

1. Setup + Foundational → base lista.
2. US1 → publicar rutas manuales (MVP).
3. US2 → plantillas + materialización automática (~70% del volumen).
4. US3 → bloqueo automático 24h.
5. US4 → solicitudes bajo demanda (~30%).

---

## Notes

- `[P]` = archivos distintos, sin dependencia pendiente.
- `status` de Route nunca se setea por asignación masiva — solo por métodos de transición (ADR-0023).
- CAA vencido bloquea la publicación, no la creación (Constitución Art. V, ADR-0013).
- Comandos idempotentes: re-ejecución sin duplicados ni doble publicación (FR-013/FR-017).
- Gap diferido (research §I): "tipos de residuo esperados por parada" se derivan del Generador/Sucursal
  en el MVP; confirmar con Operativa SANA antes de afinar la guarda de compatibilidad.
- Commit por tarea o grupo lógico; `feat(sana-3): ...` sin atribución de IA (skill `commits-y-prs`).
