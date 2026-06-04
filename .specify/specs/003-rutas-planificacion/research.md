# Research — SANA-3 Planificación de rutas (Phase 0)

Las decisiones de SANA-3 ya estaban tomadas en ADR-0023, ADR-0024 y el borrador
`docs/01-disenar/data-model-sana-3.md`. Este documento las consolida en formato
Decisión / Rationale / Alternativas. No abre decisiones nuevas. No quedan marcadores
`NEEDS CLARIFICATION` (las ambigüedades se cubren con supuestos vigentes S34/S35 y los
supuestos provisorios del spec).

---

## §A — Máquina de estados de Route

- **Decisión**: `Route.status` es columna **no `fillable`**, gobernada por métodos de dominio
  (`publish()`, `start()`, `complete()`, `close()`) con guardas, expuestos como endpoints de acción
  (`POST /routes/{uuid}/publish`, etc.). Progresión única `draft → published → in_progress → completed
  → closed`.
- **Rationale**: concentra las guardas de negocio (CAA, compatibilidad, asignación) en un punto y evita
  que un PATCH genérico salte estados. Alineado con el patrón de acción ya usado en el repo
  (`generators/{uuid}/activate`, `users/{uuid}/suspend`).
- **Alternativas**: (a) `status` editable vía PATCH — permite transiciones inválidas, rechazada;
  (b) paquete `spatie/laravel-model-states` — suma dependencia (requiere ADR), over-engineering para
  5 estados lineales.
- **Fuente**: ADR-0023.

## §B — Lock window 24h + materialización vía scheduler

- **Decisión**: dos comandos artisan **idempotentes** en el Console Scheduler nativo:
  `routes:materialize` (genera Routes en `draft` desde templates activas dentro de un horizonte) y
  `routes:publish-due` (transiciona `draft → published` las que entran en la ventana de 24h).
- **Rationale**: re-ejecutables, inspeccionables, sin estado pendiente en la cola; la cola `database`
  no sirve para delays de días. Estándar Laravel, sin motor nuevo (respeta Constitución Art. I).
- **Alternativas**: (a) jobs con delay a futuro — frágiles ante edición de templates, rechazada;
  (b) materialización lazy al abrir el día — mezcla generación con lectura y no permite el lock
  automático, rechazada.
- **Fuente**: ADR-0024.

## §C — Idempotencia de materialización

- **Decisión**: unique `(template_id, scheduled_at)` en `routes`. La materialización repetida no
  duplica; las rutas ad-hoc (sin template) usan `template_id = NULL` y no chocan (MySQL permite
  múltiples NULL en índice unique). `routes:publish-due` solo toca filas en `draft`.
- **Rationale**: garantiza FR-013/FR-017 sin lógica de dedupe en código.
- **Alternativas**: control por flag/última-corrida — más estado y menos robusto. Rechazada.
- **Fuente**: ADR-0024, data-model-sana-3.md.

## §D — Entidad `route_stops` (paradas congeladas)

- **Decisión**: la Route concreta tiene sus propias paradas (`route_stops`), copiadas de
  `route_template_stops` al materializar; las rutas ad-hoc las crean directo. La edición de la
  plantilla **no** afecta rutas ya generadas (FR-014).
- **Rationale**: el flujo SANA-4 (F1) consume las paradas de la **ruta**, no del template; una ruta
  ad-hoc no tiene template del cual leer.
- **Alternativas**: que la PWA lea siempre del template — imposible para ad-hoc y rompe el congelado.
  Rechazada.
- **Fuente**: data-model-sana-3.md (cambio #1 vs. modelo heredado).

## §E — Tenancy y validación cross-tenant

- **Decisión**: todas las entidades usan `BelongsToOperator`. `route_template_stops` y `route_stops`
  heredan `operator_id` del padre (`tenantParentRelation('template'|'route')`, ADR-0016). Las FKs
  asignables (`driver_id`, `vehicle_id`, `plant_id`, `sucursal_id`, `assigned_route_id`) se validan
  contra el operador activo en el FormRequest (patrón `StoreDriverRequest`, `Closure`).
- **Rationale**: el global scope filtra `SELECT`, pero **no** valida FKs que llegan en el request; sin
  esa guarda explícita se podría vincular datos de otro operador.
- **Alternativas**: confiar solo en el global scope — insuficiente para FKs entrantes. Rechazada.
- **Fuente**: ADR-0003/0016, patrón existente en `app/Http/Requests/Drivers/`.

## §F — Guarda de publicación (CAA + compatibilidad)

- **Decisión**: `publish()` valida: ≥1 parada, chofer y vehículo asignados, CAA vigente del Operator y
  de cada Generador de las paradas (ADR-0013, REGLA-042), y compatibilidad de los tipos de residuo de
  las paradas con `vehicle_residue_type` y `plant_residue_type` (S20 permite transporte mixto). Si
  falla, 422 y la ruta queda en `draft`; en `routes:publish-due` se señala para revisión, sin forzar.
- **Rationale**: la publicación es la barrera regulatoria; nunca se saltea (Constitución Art. V).
- **Alternativas**: validar solo al crear — el estado puede cambiar entre creación y publicación.
  Rechazada.
- **Fuente**: ADR-0013, Constitución Art. V.

## §G — Catálogo de permisos

- **Decisión**: agregar a `app/Auth/Permissions.php`: `route.view`, `route.create`, `route.update`,
  `route.publish`, `route.close`, `route.delete`; `route_template.view/create/update/delete`;
  `pickup_request.view/create/assign/cancel`. Asignarlos al rol **Administrativo** en `RoleSeeder`. El
  permiso existente `route.view_own` (Recolector) se mantiene para la vista de la PWA (SANA-4).
- **Rationale**: autorización siempre por permiso (Constitución Art. VI); `PermissionSeeder` levanta el
  catálogo por reflexión, así que solo hay que sumar constantes y asignar en `RoleSeeder`.
- **Alternativas**: un único permiso `route.manage` — pierde granularidad para separar ver/publicar.
  Rechazada.
- **Fuente**: ADR-0002, Constitución Art. VI.

## §H — Recurrencia de plantillas

- **Decisión**: `recurrence` JSON con formato mínimo `{ "freq": "weekly", "days_of_week": [1,3,5] }`.
  Solo `weekly` en el MVP (S35).
- **Rationale**: cubre la agenda fija (~70%, S15) con el mínimo de complejidad; el parser se extiende si
  P21 trae quincenal/mensual.
- **Alternativas**: motor cron-like genérico — complejidad innecesaria para el MVP. Rechazada.
- **Fuente**: S35, ADR-0024.

## §I — Origen de "tipos de residuo esperados por parada" (RESUELTO, P60)

- **Decisión (P60, 2026-06-04 — Opción A)**: los tipos esperados son un **atributo de la Sucursal**
  (`residue_types` habilitados por sucursal, pivote `sucursal_residue_type`). No dependen del contrato
  (SANA-6).
- **Alcance en SANA-3**: NO se modela todavía. La guarda de publicación valida sólo vehículo↔planta
  (§F). El pivote `sucursal_residue_type` y la validación por parada se agregan **antes de SANA-4** (la
  PWA los consume en F1).
- **Alternativas descartadas**: (B) tomar del contrato → acoplaba SANA-4 a SANA-6; (C) capturar recién
  en el Pickup → perdía la validación "esperado vs. encontrado" en campo.
- **Fuente**: P60 (decisión), supuesto S36.
