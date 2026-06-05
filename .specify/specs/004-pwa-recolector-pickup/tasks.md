---
description: "Task list — SANA-4 PWA del Recolector (recolección con troquel digital)"
---

# Tasks: PWA del Recolector — recolección con troquel digital (SANA-4)

**Input**: Design documents from `.specify/specs/004-pwa-recolector-pickup/`

**Prerequisites**: plan.md, spec.md, research.md, data-model.md, contracts/ (chofer-ruta, pickups-sync, correcciones)

**Tests**: INCLUIDOS. El repo exige tests (CLAUDE.md "tests obligatorios") y el plan define un set de
gating (idempotencia de sync, inmutabilidad, TRQ con lock pesimista, cadena de correcciones, aislamiento
multi-tenant, segregación de funciones). Se escriben antes/junto a la implementación de cada historia.

**Organization**: tareas agrupadas por user story (US1–US5) para implementar y testear cada una de forma
independiente. **Back-first** (la PWA no tiene contra qué hablar sin el back); las tareas de front viven
en el repo `sana-front` y están marcadas con `[FRONT]`.

## Format: `[ID] [P?] [Story] Description`

- **[P]**: paralelizable (archivos distintos, sin dependencias pendientes)
- **[Story]**: a qué user story pertenece (US1–US5)
- **[FRONT]**: tarea en el repo `sana-front` (PWA), no en `sana-back`
- Rutas de archivo exactas en la descripción

## Convenciones de rutas

- **Back** (`sana-back`): `app/`, `database/migrations/`, `routes/api.php`, `tests/`
- **Front** (`sana-front`): `src/features/recolector/`
- Dominio de servicios back: `App\Services\Trazabilidad` (Constitución Art. IX)

---

## Phase 1: Setup (Shared Infrastructure)

**Purpose**: dependencias e infraestructura compartida antes de cualquier historia.

- [ ] T001 Instalar `barryvdh/laravel-dompdf:^3.0` vía `composer require` (ADR-0027) y verificar `vendor/`; agregar el paquete a la tabla "Paquetes clave" de `CLAUDE.md`
- [ ] T002 [P] Configurar el disco de archivos para fotos y PDFs de troquel (S3 o compatible) en `config/filesystems.php` y documentar las variables (`FILESYSTEM_DISK`, credenciales S3) en `.env.example`
- [ ] T003 [P] Crear el directorio del bounded context `app/Services/Trazabilidad/` y `app/Http/Controllers/Api/Trazabilidad/` (carpetas + `.gitkeep` si hace falta) según la estructura del plan
- [ ] T004 [P] [FRONT] Scaffold del módulo `src/features/recolector/` en `sana-front` con `vite-plugin-pwa` + Dexie (ADR-0006), service worker base y registro del manifest

---

## Phase 2: Foundational (Blocking Prerequisites)

**Purpose**: esquema, modelos y máquina de estados que TODAS las historias necesitan.

**⚠️ CRITICAL**: ninguna user story puede empezar hasta completar esta fase.

### Migraciones (familia Pickup — data-model.md)

- [ ] T005 [P] Migración `pickups` en `database/migrations/` — `uuid char(36) unique` (cliente), `operator_id`, `route_id`, `sucursal_id`, `responsible_id` nullable, `code` unique nullable, `status` enum(pending,arrived,in_progress,completed,cancelled), GPS/timestamps arrived/completed `DECIMAL(10,7)`, `signature_data`, `signature_hash char(64)`, `troquel_pdf_url`, `cancellation_reason` enum, `cancellation_notes`, soft delete; índices `unique(uuid)`, `idx(operator_id, route_id)`, `idx(route_id)`
- [ ] T006 [P] Migración `pickup_items` — `uuid` cliente, `pickup_id` FK cascade, `residue_type_id` FK restrict, `bag_count` smallint unsigned, `declared_weight_kg decimal(8,2)`, `notes`
- [ ] T007 [P] Migración `pickup_attachments` — `uuid` cliente, `pickup_id` FK cascade, `type` enum(bags_photo,scale_photo), `file_path`, `file_size`, `mime_type`, `uploaded_at`, `uploaded_by_user_id` FK
- [ ] T008 [P] Migración `pickup_corrections` — `uuid`, `pickup_id` FK, `field_corrected`, `old_value`, `new_value`, `reason`, `requested_by_user_id` FK, `approved_by_user_id` FK nullable, `status` enum(pending,approved,rejected), `approved_at`, `pdf_url`
- [ ] T009 [P] Migración `pickup_tags` — `code` unique, `operator_id` FK, `assigned_to_driver_id` FK nullable, `assigned_at`, `pickup_id` FK nullable, `used_at`, `status` enum(issued,assigned,used,lost)
- [ ] T010 [P] Migración `pickup_code_sequences` — PK compuesta `(operator_id, date)`, `last_sequence int default 0`
- [ ] T011 Ejecutar `php artisan migrate` y verificar el esquema (las FKs cruzan tablas → corre después de T005-T010)

### Modelos (uuid de cliente + multi-tenant + máquina de estados)

- [ ] T012 [P] Modelo `app/Models/Pickup.php` — `BelongsToOperator`, `Auditable`, `SoftDeletes`; **`uuid` fillable** (aceptar el del cliente, NO `HasUuid` autogenerado — ADR-0007); `status` **NO fillable**; relaciones belongsTo Operator/Route/GeneratorSucursal/GeneratorResponsible + hasMany items/attachments/corrections
- [ ] T013 [P] Modelos `app/Models/PickupItem.php` y `app/Models/PickupAttachment.php` — `uuid` fillable de cliente, belongsTo Pickup
- [ ] T014 [P] Modelos `app/Models/PickupCorrection.php`, `app/Models/PickupTag.php`, `app/Models/PickupCodeSequence.php` (este último sin auto-increment, PK compuesta)
- [ ] T015 Máquina de estados de `Pickup` por métodos de dominio (`markArrived()`, `complete()`, `cancel()`) con guardas de transición; `completed`/`cancelled` no vuelven atrás (Art. V — inmutabilidad). Depende de T012
- [ ] T016 [P] Factories en `database/factories/` para Pickup/PickupItem/PickupAttachment/PickupCorrection/PickupTag/PickupCodeSequence; `status` vía `afterCreating`+`forceFill` (convención del repo)

### Tests de fundación

- [ ] T017 [P] Test de esquema `tests/Feature/Database/PickupsSchemaTest.php` (y el resto de la familia): columnas, enums, `unique(uuid)`, FKs, índices — driver SQLite
- [ ] T018 [P] Test unitario `tests/Unit/Trazabilidad/PickupStateMachineTest.php`: transiciones válidas/ inválidas; `completed` es inmutable

**Checkpoint**: esquema + modelos + máquina de estados listos. Las user stories pueden empezar.

---

## Phase 3: User Story 1 — Ver la ruta del día e iniciar turno (Priority: P1) 🎯 MVP

**Goal**: el Recolector descarga su ruta publicada del día (F1) con los maestros para operar offline.

**Independent Test**: con una ruta publicada y asignada al chofer, `GET /me/route-today` devuelve sus
paradas en orden con `expected_residue_types`; otro chofer/operador no ve esa ruta; sin ruta → 404
`route.none_today`.

### Tests for User Story 1 ⚠️

- [ ] T019 [P] [US1] Contract test `tests/Feature/Http/Controllers/Api/Trazabilidad/ChoferRouteControllerTest.php`: 200 con shape del contrato `chofer-ruta.md`; 403 sin `route.view_own`; 404 `route.none_today`; aislamiento multi-tenant (no ve la ruta de otro operador/chofer)

### Implementation for User Story 1

- [ ] T020 [US1] `app/Services/Trazabilidad/ChoferRouteService.php`: resuelve la ruta del día del chofer autenticado (su `driver_id`, estado published/in_progress), arma paradas en orden con `expected_residue_types` desde `sucursal_residue_type` (P60) y responsables habilitados + `pickup_tags` asignados
- [ ] T021 [P] [US1] `app/Http/Resources/Trazabilidad/ChoferRouteResource.php` (+ resources anidados de stop/sucursal) según el JSON del contrato
- [ ] T022 [US1] `app/Http/Controllers/Api/Trazabilidad/ChoferRouteController.php` (`show`/`routeToday`) usando el service; ruta `GET /api/v1/me/route-today` en `routes/api.php` con middleware `[sanctum, resolve.operator, can:route.view_own]`; error 404 `route.none_today`
- [ ] T023 [P] [US1] [FRONT] Vista "inicio de turno" en `src/features/recolector/views/`: fetch de `/me/route-today`, persistir la ruta en Dexie, render de paradas en orden; estados "sin rutas hoy" y "la descarga inicial requiere conexión"

**Checkpoint**: el chofer ve su ruta en mobile (online y, tras la descarga, offline). MVP demostrable.

---

## Phase 4: User Story 2 — Ejecutar recolección y emitir troquel (Priority: P1)

**Goal**: registrar el retiro en una parada (GPS, QR, ítems, foto, firma), crear el Pickup completado y
emitir el troquel digital (F2 + F5).

**Independent Test**: `POST /pickups` con firma crea el Pickup `completed`; el `GenerateTroquelJob`
asigna `code` TRQ único, hash SHA-256, sube PDF a S3 y notifica; reintentar un `completed` con payload
distinto → 409 `pickup.immutable`.

### Tests for User Story 2 ⚠️

- [ ] T024 [P] [US2] Feature test `tests/Feature/Http/Controllers/Api/Trazabilidad/PickupSyncControllerTest.php`: crea Pickup+items (201), `code` null hasta el job; `tag_code` ya usado → 422 `pickup.tag_used`; CAA vencido → 422 `pickup.caa_expired`; inmutabilidad → 409 `pickup.immutable`
- [ ] T025 [P] [US2] Test `tests/Feature/Trazabilidad/GenerateTroquelJobTest.php`: asigna TRQ correlativo, persiste `code`/`signature_hash`/`troquel_pdf_url`, despacha el email; **lock pesimista** — dos jobs concurrentes no asignan el mismo TRQ (gating)
- [ ] T026 [P] [US2] Test `tests/Feature/Trazabilidad/PickupAttachmentControllerTest.php`: subida multipart idempotente por `uuid` del attachment

### Implementation for User Story 2

- [ ] T027 [P] [US2] `app/Http/Requests/Trazabilidad/SyncPickupRequest.php`: valida `uuid` (cliente), `route_uuid`, `sucursal_uuid`, `responsible_uuid`, GPS, `signature_data`, `tag_code`, `items[]` (contrato `pickups-sync.md`)
- [ ] T028 [US2] `app/Services/Trazabilidad/PickupSyncService.php`: `updateOrCreate(['uuid' => ...])` **idempotente**; valida `tag_code` (marca el `pickup_tag` como `used`, conflicto si ya usado); valida CAA operador/generador; crea items; setea `immutable_at`/estado `completed` y dispara el evento
- [ ] T029 [P] [US2] `app/Http/Resources/PickupResource.php` (status, code nullable, troquel_pdf_url, items)
- [ ] T030 [US2] `app/Http/Controllers/Api/Trazabilidad/PickupSyncController.php` `store` + ruta `POST /api/v1/pickups` con middleware `[sanctum, resolve.operator, can:pickup.complete]`; respuestas 201/200/409/422 del contrato
- [ ] T031 [US2] `PickupCompletedEvent` + `GenerateTroquelListener` (despacha el job a la cola database)
- [ ] T032 [US2] `app/Jobs/GenerateTroquelJob.php`: asigna `code` `TRQ-{YYMMDD}-{NNNN}` con `lockForUpdate` sobre `pickup_code_sequences` ANTES de renderizar; render Blade → DomPDF (ADR-0027); SHA-256 sobre bytes finales; sube a S3 (URL firmada); persiste en el Pickup; despacha `SendTroquelEmailJob`; 3 reintentos con backoff; **reusa el TRQ** en reintentos (no reasigna)
- [ ] T033 [P] [US2] Plantilla Blade `resources/views/trazabilidad/troquel.blade.php` (CSS compatible con DomPDF: tablas/float, foto + firma embebidas) con datos del Pickup, GPS, timestamps y código TRQ
- [ ] T034 [P] [US2] `app/Jobs/SendTroquelEmailJob.php` + Mailable con el PDF adjunto al `GeneratorResponsible` que firmó (canal obligatorio Art. V); reintentos independientes
- [ ] T035 [US2] `app/Http/Controllers/Api/Trazabilidad/PickupAttachmentController.php` `store` (multipart, idempotente por uuid, sube a S3) + ruta `POST /api/v1/pickups/{uuid}/attachments`
- [ ] T036 [US2] [FRONT] Vista de parada en `src/features/recolector/views/`: marcar llegada (GPS), escaneo QR del talonario, carga de ítems/bolsas/peso, captura de foto, firma en canvas HTML5; arma el payload del Pickup con `uuid` de cliente

**Checkpoint**: una recolección online completa emite su troquel con código único y PDF en S3.

---

## Phase 5: User Story 3 — Operar sin señal y sincronizar (Priority: P2)

**Goal**: capturar recolecciones offline y sincronizarlas automáticamente al volver la señal, sin
duplicar (el back ya es idempotente desde US2; acá se construye la cola del cliente).

**Independent Test**: completar pickups offline, recuperar señal → suben una sola vez (0 duplicados) y
recién entonces obtienen TRQ; reintentar uno ya sincronizado → reconocido (no duplica); ver estado por
recolección; banner a las ~24h.

### Tests for User Story 3 ⚠️

- [ ] T037 [P] [US3] Test back `tests/Feature/Http/Controllers/Api/Trazabilidad/PickupSyncIdempotencyTest.php`: mismo `uuid` reenviado → 200 con el registro existente (0 duplicados); cola con varios uuids → todos persistidos una vez
- [ ] T038 [P] [US3] [FRONT] Tests vitest de la cola de sync en `sana-front`: dedup por uuid, reintentos, marcado de conflicto sin frenar la cola

### Implementation for User Story 3

- [ ] T039 [US3] [FRONT] Cola de sincronización en `src/features/recolector/service/`: persistir capturas en Dexie, background sync del service worker, envío secuencial, manejo de 201/200/409/422
- [ ] T040 [P] [US3] [FRONT] UI de estado por recolección (sincronizada / pendiente / con conflicto) y banner de alerta a las ~24h sin sincronizar (FR-012)
- [ ] T041 [P] [US3] [FRONT] Manejo de conflicto `pickup.tag_used`: marcar la captura para revisión sin bloquear el resto de la cola (FR-013)

**Checkpoint**: US1+US2+US3 funcionan; el diferencial offline-first queda validado.

---

## Phase 6: User Story 4 — Cancelar una parada (Priority: P2)

**Goal**: cancelar una parada con motivo (F2b); no emite troquel.

**Independent Test**: `POST /pickups/{uuid}/cancel` con motivo deja el Pickup `cancelled` con
ubicación/hora y sin `code`; cancelar uno ya `completed` → 409 `pickup.immutable`.

### Tests for User Story 4 ⚠️

- [ ] T042 [P] [US4] Test `tests/Feature/Http/Controllers/Api/Trazabilidad/PickupCancelTest.php`: cancela con motivo válido (201, sin troquel); motivo inválido → 422; ya completado → 409 `pickup.immutable`; idempotente por uuid

### Implementation for User Story 4

- [ ] T043 [P] [US4] `app/Http/Requests/Trazabilidad/CancelPickupRequest.php`: valida `cancellation_reason` (enum acotado) + GPS
- [ ] T044 [US4] Método `cancel` en `PickupSyncService` + `PickupSyncController` y ruta `POST /api/v1/pickups/{uuid}/cancel` (`can:pickup.complete`); estado `cancelled`, sin troquel
- [ ] T045 [P] [US4] [FRONT] UI de cancelación de parada con selección de motivo en `src/features/recolector/views/`

**Checkpoint**: la ruta queda consistente aun cuando una parada no se puede recolectar.

---

## Phase 7: User Story 5 — Corrección post-firma con aprobación (Priority: P3)

**Goal**: un Administrativo registra una corrección de un Pickup firmado y **otro** la aprueba
(segregación de funciones, F4); el original queda inmutable y se genera un PDF hijo encadenado. Los
permisos `pickup_correction.create`/`approve` ya existen (agregados fuera de spec-kit).

**Independent Test**: crear corrección (pending) y aprobarla con un segundo usuario → approved + PDF
hijo; aprobar con el mismo usuario → 409 `correction.same_user`; el Pickup original sigue inmutable.

### Tests for User Story 5 ⚠️

- [ ] T046 [P] [US5] Test `tests/Feature/Http/Controllers/Api/Trazabilidad/PickupCorrectionControllerTest.php`: crea (201) con `can:pickup_correction.create`; aprueba con OTRO usuario (200) con `can:pickup_correction.approve`; `approved_by == requested_by` → 409 `correction.same_user`; corrección no `pending` → 409 `correction.invalid_state`; original inmutable
- [ ] T047 [P] [US5] Test de cadena: una corrección de una corrección referencia al PDF inmediato anterior

### Implementation for User Story 5

- [ ] T048 [P] [US5] `app/Http/Requests/Trazabilidad/CreateCorrectionRequest.php` (`field_corrected`, `old_value`, `new_value`, `reason`) y request de decisión (`approved|rejected`)
- [ ] T049 [US5] `app/Services/Trazabilidad/PickupCorrectionService.php`: `create` (status pending, `requested_by_user_id` = auth) y `approve` (regla `approved_by_user_id != requested_by_user_id`; valida estado pending; dispara el job de PDF hijo si approved)
- [ ] T050 [US5] `app/Http/Controllers/Api/Trazabilidad/PickupCorrectionController.php` + rutas `POST /api/v1/pickups/{uuid}/corrections` (`can:pickup_correction.create`) y `POST /api/v1/pickup-corrections/{uuid}/approve` (`can:pickup_correction.approve`)
- [ ] T051 [P] [US5] `app/Jobs/GenerateCorrectionPdfJob.php`: PDF hijo encadenado con su propio SHA-256 y referencia al TRQ original; sube a S3; email de original + corrección al responsable que firmó
- [ ] T052 [P] [US5] [FRONT] Vista de corrección en el panel del Administrativo (back-office, `sana-front`): registrar corrección y aprobar/rechazar (segunda persona)

**Checkpoint**: integridad/auditoría del comprobante con segregación de funciones.

---

## Phase 8: Polish & Cross-Cutting Concerns

- [ ] T053 [P] Seeder `PickupTagSeeder` (talonarios demo por operador) para el flujo end-to-end del quickstart
- [ ] T054 [P] Anotaciones Swagger/OpenAPI (`l5-swagger`) en los controllers de Trazabilidad
- [ ] T055 [P] Documentar el flujo de validación: correr `quickstart.md` end-to-end (back + PWA/HTTPS)
- [ ] T056 Pasar `./vendor/bin/pint` y `php artisan test` completo (suite verde, incluido el gating de SANA-4)
- [ ] T057 [P] [FRONT] `RecolectorLayout` mobile-first pulido (ADR-0026) + verificación de instalación PWA sobre HTTPS (ADR-0025) en device real

---

## Dependencies & Execution Order

### Phase Dependencies

- **Setup (Phase 1)**: sin dependencias.
- **Foundational (Phase 2)**: depende de Setup; **bloquea** todas las historias. (T011 migrate después de T005-T010; T015 después de T012.)
- **User Stories (Phase 3+)**: dependen de Foundational.
  - US1 (P1) y US2 (P1) son el MVP. US2 depende de la máquina de estados (T015) pero no de US1.
  - US3 (P2) depende del endpoint de sync de US2 (idempotencia ya construida ahí).
  - US4 (P2) depende del Pickup/service de US2.
  - US5 (P3) depende del Pickup completado de US2 (corrige sobre un troquel emitido).
- **Polish (Phase 8)**: depende de las historias deseadas completas.

### Within Each User Story

- Tests escritos y en rojo antes de implementar.
- Migraciones → Modelos → Services → Controllers/Rutas → Resources → Front.

### Parallel Opportunities

- Todas las migraciones T005-T010 en paralelo (archivos distintos); modelos T012-T014 en paralelo.
- Por historia, los tests marcados [P] y los Resources/Requests/Jobs en archivos distintos corren en paralelo.
- Back y front de una misma historia pueden avanzar en paralelo una vez fijado el contrato.

---

## Parallel Example: Foundational (Phase 2)

```bash
# Migraciones de la familia Pickup en paralelo:
Task: "T005 Migración pickups"
Task: "T006 Migración pickup_items"
Task: "T007 Migración pickup_attachments"
Task: "T008 Migración pickup_corrections"
Task: "T009 Migración pickup_tags"
Task: "T010 Migración pickup_code_sequences"
# luego T011 migrate, después modelos T012-T014 en paralelo.
```

---

## Implementation Strategy

### MVP First (US1 + US2)

1. Phase 1 Setup → Phase 2 Foundational (CRÍTICO).
2. Phase 3 US1 (ver ruta del día) → **validar**: el chofer ve su ruta en mobile.
3. Phase 4 US2 (recolección + troquel) → **validar**: una recolección online emite troquel.
4. Demo del MVP (back + primera iteración read-only/online del front, ver §5 del handoff).

### Incremental Delivery

US1 → US2 (MVP) → US3 (offline real) → US4 (cancelación) → US5 (correcciones). Cada historia agrega
valor sin romper las anteriores.

---

## Notes

- `status` de Pickup **NO fillable**; transiciones por métodos de dominio (factories usan `forceFill`).
- Entidades offline aceptan el **`uuid` del cliente** (ADR-0007); idempotencia con `updateOrCreate(['uuid'])`.
- En tests: SQLite; **bindear el operador DESPUÉS de crear fixtures** (los factories transitivos crean
  tenants inline). Convención del repo.
- El **TRQ se asigna en el servidor** (lock pesimista), nunca offline; se reusa en reintentos del job.
- Permisos `pickup_correction.create`/`approve` ya en el catálogo + RoleSeeder (fuera de este tasks.md).
- Commits atómicos, sin atribución de IA (regla del repo).
