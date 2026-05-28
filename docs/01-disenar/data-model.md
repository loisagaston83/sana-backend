# Modelo de datos — SANA MVP

Fecha: 2026-05-19. Emergido del discovery completo (Rondas 1-4).
Actualizado: 2026-05-27. Reconciliado con resoluciones SANA-1 Phase 1 (NC-1..NC-8, Gate 1, §E).

**Convenciones:**
- `id` en todas las tablas = `bigint unsigned auto_increment` (interno) + `uuid char(36) unique` (API/offline).
- `operator_id` en todas las entidades de dominio = multi-tenant.
- `timestamps` = `created_at`, `updated_at`.
- `soft delete` = `deleted_at` (donde se indica).
- `auditable` = integración `owen-it/laravel-auditing`.
- Coordenadas = `DECIMAL(10,7)` (WGS84).
- Timestamps = UTC en DB, se renderizan en `operator.default_timezone`.

---

## Entidades de plataforma

### users

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| name | string | |
| email | string unique | unicidad a nivel sistema (no por operador) |
| email_verified_at | timestamp nullable | estándar Laravel |
| password | string nullable hashed | null mientras `pending_activation` [NC-3] |
| status | enum: active, suspended, pending_activation | tercer valor para flujo de activación [NC-3] |
| activated_at | timestamp nullable | se setea al completar activación [NC-3] |
| last_login_at | timestamp nullable | exigido por flujo F1 [§E] |
| failed_login_attempts | int unsigned default 0 | DB-backed, bloqueo por intentos [NC-4] |
| locked_until | timestamp nullable | bloqueo 15 min tras 5 intentos [NC-4] |
| remember_token | string nullable | estándar Laravel |
| timestamps | | |
| soft delete | deleted_at | |

### operators (tenant principal)

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| business_name | string | Razón social |
| cuit | string unique | |
| caa_number | string nullable | CAA del Operator (transportista) — ADR-0013 |
| caa_expires_at | date nullable | vencimiento bloquea operaciones principales (REGLA-042) |
| municipal_license | string nullable | |
| provincial_license | string nullable | |
| default_timezone | string | default: America/Argentina/Buenos_Aires |
| default_currency | string | default: ARS |
| logo_url | string nullable | |
| status | enum: active, suspended | |
| timestamps | | |
| auditable | | |

### operator_user (pivot enriquecido)

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | modelo propio `OperatorUser` |
| operator_id | FK operators | |
| user_id | FK users | |
| joined_at | timestamp | fecha de alta del vínculo |
| status | enum: active, revoked | `revoked` = Admin quitó el acceso (H-USER-04) |
| timestamps | | |

UNIQUE `(operator_id, user_id)`. Independiente de Spatie: `GET /me/operators` se sirve solo de esta tabla (filtrando `status=active`). Roles y permisos por par (usuario, operador) vía Spatie en modo teams (ADR-0012).

### user_activation_tokens

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| user_id | FK users | |
| token | string unique | hash; el valor plano viaja solo en el email |
| expires_at | timestamp | 48 h [NC-7] |
| used_at | timestamp nullable | single-use |
| created_at | timestamp | |

`password_reset_tokens` (estándar Laravel) cubre la recuperación de contraseña; `user_activation_tokens` cubre el flujo de alta con activación por email (48 h, single-use, renovable) [NC-7].

---

## Autorización — Spatie `laravel-permission` en modo teams

`config('permission.teams') = true`. `team_id` se interpreta siempre como `operator_id`. Los **roles** y **permisos** del sistema son globales (`team_id = null`): los 5 roles y el catálogo de permisos se definen una sola vez en seed. El **scope por (usuario, operador)** vive en los pivots de asignación, que llevan `team_id`. — ADR-0012 / NC-1.

### roles

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| team_id | bigint unsigned nullable | `null` = rol global del sistema |
| name | string | `Generador`, `Recolector`, `Operador`, `Administrativo`, `Gerencia` |
| guard_name | string | `web` (Sanctum stateful) |
| timestamps | | |

UNIQUE `(team_id, name, guard_name)`. Roles fijos, sin custom, poblados por `PermissionSeeder` (idempotente).

### permissions

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| team_id | bigint unsigned nullable | `null` = permiso global |
| name | string | p. ej. `user.create`, `generator.activate`, `pickup.create` |
| guard_name | string | `web` |
| timestamps | | |

### model_has_roles (lleva `team_id`)

| Campo | Tipo | Notas |
|---|---|---|
| role_id | FK roles | |
| model_type | string | `App\Models\User` |
| model_id | bigint | = `users.id` |
| team_id | bigint unsigned | **= `operator_id`** del par (usuario, operador) |

PK `(team_id, role_id, model_id, model_type)`. El mismo usuario puede ser `Administrativo` con `team_id = A` y `Recolector` con `team_id = B`.

### model_has_permissions (lleva `team_id`)

| Campo | Tipo | Notas |
|---|---|---|
| permission_id | FK permissions | |
| model_type | string | |
| model_id | bigint | |
| team_id | bigint unsigned | = `operator_id` |

### role_has_permissions

| Campo | Tipo | Notas |
|---|---|---|
| permission_id | FK permissions | |
| role_id | FK roles | |

PK `(permission_id, role_id)`. Sin `team_id` (la relación rol↔permiso es global).

---

## Auditoría — `owen-it/laravel-auditing`

### audits

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| user_type | string nullable | `App\Models\User` |
| user_id | bigint nullable | actor |
| event | string | `created`, `updated`, `deleted` (modelos) **o** `login`, `logout`, `password_changed`, `password_reset`, `account_locked`, `operator_switched` (auth) |
| auditable_type | string | ver convención sentinel |
| auditable_id | bigint unsigned | ver convención sentinel |
| old_values | json | |
| new_values | json | |
| url | string nullable | |
| ip_address | string nullable | |
| user_agent | string nullable | |
| tags | string nullable | `auth` para eventos de auth; `master-data` para CRUDs |
| created_at | timestamp | |

**Convención sentinel para eventos de auth** (no-modelo): `auditable_type = 'auth-event'`, `auditable_id = users.id` del sujeto. Para login fallido sin usuario resuelto: `auditable_id = 0`, email intentado en `new_values.attempted_email`. `tags = 'auth'`. Cubre REGLA-028/030 (login, logout, password_changed, password_reset, account_locked, operator_switched) sin crear tabla nueva.

---

## Entidades de dominio — Generador

### generators

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | |
| business_name | string | |
| cuit | string | Obligatorio |
| category | enum: hospital, clinic, lab, office, pharmacy, vet, other | |
| size | enum: large, medium, small | |
| sector | enum: public, private | |
| opds_registration | string nullable | |
| municipal_license | string nullable | CABA |
| sisa_code | string nullable | Sector salud |
| caa_number | string nullable | CAA del Generator [NC-2 / ADR-0013] |
| caa_issued_at | date nullable | emisión [NC-2] |
| caa_expires_at | date nullable | vigente requerido para prospect → active (REGLA-035) [NC-2] |
| status | enum: prospect, active, suspended, inactive | |
| status_changed_at | timestamp nullable | |
| status_reason | text nullable | |
| notes | text nullable | |
| timestamps | | |
| soft delete | deleted_at | |
| auditable | | |

### generator_sucursales

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| generator_id | FK generators | |
| operator_id | FK operators | denormalizado — para `BelongsToOperator` sin join [Gate 1] |
| alias | string | "Sede Central", "Anexo Florida" |
| address_street | string | |
| address_number | string | |
| address_apartment | string nullable | |
| address_city | string | |
| address_province | string | |
| address_postal_code | string | |
| latitude | decimal(10,7) | |
| longitude | decimal(10,7) | |
| phone | string nullable | |
| contact_email | string nullable | |
| business_hours | json nullable | {lun:"8-17", sab:"8-12"} |
| pickup_window | string nullable | "8-12" |
| special_instructions | text nullable | |
| jurisdiction | enum: nacional, baires_provincia, caba, larioja, otro | |
| active | boolean default true | |
| timestamps | | |
| soft delete | deleted_at | |

### generator_responsibles

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| sucursal_id | FK generator_sucursales | |
| operator_id | FK operators | denormalizado — para multi-tenant directo [Gate 1] |
| name | string | |
| dni | string | |
| role | string nullable | "Jefe de Residuos", "Enfermero a cargo" |
| phone | string nullable | |
| email | string nullable | |
| active | boolean default true | desactivar ≠ borrar |
| timestamps | | |

---

## Entidades de dominio — Transporte

### vehicles

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | |
| plate | string | Dominio/patente |
| brand, model | string | |
| year | smallint | |
| vehicle_type | enum: pickup, truck_small, truck_medium, truck_large | |
| max_capacity_kg | decimal(8,2) | |
| allowed_states | json | ["solid","liquid"] |
| caa_number | string nullable | |
| caa_expires_at | date nullable | |
| insurance_expires_at | date nullable | |
| vtv_expires_at | date nullable | |
| status | enum: active, in_maintenance, retired | |
| notes | text nullable | |
| timestamps | | |
| soft delete | | |
| auditable | | |

### vehicle_residue_type (pivot M:N)

| Campo | Tipo |
|---|---|
| vehicle_id | FK vehicles |
| residue_type_id | FK residue_types |

### drivers

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| user_id | FK users | 1:1 con User dentro del operador (unique compuesto en migración, ver `.specify/specs/001-auth-multi-tenant/data-model.md` + ADR-0014) |
| operator_id | FK operators | |
| first_name, last_name | string | |
| dni | string | |
| phone | string nullable | |
| license_number | string | |
| license_class | string | B1, C, D2, etc. |
| license_expires_at | date | |
| hazardous_training_cert | string nullable | |
| hazardous_training_expires_at | date nullable | |
| preferred_zone | string nullable | |
| weekly_days_off | json | [0,6] = dom y sab libres |
| status | enum: active, on_leave, inactive | |
| notes | text nullable | |
| timestamps | | |
| soft delete | | |
| auditable | | |

### plants

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | |
| name | string | "Planta La Rioja" |
| address_street, address_number | string | |
| address_city, address_province | string | |
| latitude | decimal(10,7) | |
| longitude | decimal(10,7) | |
| active | boolean default true | |
| timestamps | | |
| soft delete | deleted_at | baja lógica — requiere sin recepciones activas (H-ADMIN-10) [§E/REGLA-031] |

### plant_residue_type (pivot M:N)

| Campo | Tipo |
|---|---|
| plant_id | FK plants |
| residue_type_id | FK residue_types |

PK `(plant_id, residue_type_id)`. Tipos de residuo que la planta puede tratar (H-ADMIN-10) [Gate 1 — micro-gap 1].

---

## Entidades de dominio — Rutas

### route_templates

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | |
| plant_id | FK plants | Destino de la ruta |
| name | string | "Ruta Norte Lunes" |
| recurrence | json | {days_of_week:[1,3,5], freq:"weekly"} |
| active | boolean default true | |
| timestamps | | |

### route_template_stops (paradas de la plantilla)

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| template_id | FK route_templates | |
| sucursal_id | FK generator_sucursales | |
| sequence_order | tinyint | Orden de visita |
| estimated_duration_min | smallint nullable | |

### pickup_requests

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | |
| sucursal_id | FK generator_sucursales | |
| urgency | enum: normal, urgent | |
| preferred_window | string nullable | "14-17" |
| notes | text nullable | |
| status | enum: pending, assigned, cancelled | |
| assigned_route_id | FK routes nullable | |
| timestamps | | |

### routes

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | |
| plant_id | FK plants | Destino |
| driver_id | FK drivers nullable | Asignado por Admin |
| vehicle_id | FK vehicles nullable | Asignado por Admin |
| template_id | FK route_templates nullable | Origen: plantilla |
| scheduled_at | date | Fecha de ejecución |
| status | enum: draft, published, in_progress, completed, closed | |
| published_at | timestamp nullable | Cuando se hace lock |
| started_at, completed_at, closed_at | timestamp nullable | |
| notes | text nullable | |
| timestamps | | |
| auditable | | |

---

## Entidades de dominio — Recolección

### pickups

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | **Generado en cliente (D7)** |
| operator_id | FK operators | |
| route_id | FK routes | |
| sucursal_id | FK generator_sucursales | |
| responsible_id | FK generator_responsibles nullable | Quién firmó |
| code | string unique | TRQ-{YYMMDD}-{NNNN} |
| status | enum: pending, arrived, in_progress, completed, cancelled | |
| arrived_at | timestamp nullable | GPS al llegar |
| arrived_lat, arrived_lng | decimal(10,7) nullable | |
| completed_at | timestamp nullable | GPS al confirmar firma |
| completed_lat, completed_lng | decimal(10,7) nullable | |
| signature_data | text nullable | Base64 de la firma |
| cancellation_reason | enum nullable: no_responsible_present, no_residues_today, sucursal_closed, refused_signature, other | |
| cancellation_notes | text nullable | |
| timestamps | | |
| soft delete | | |
| auditable | | |

### pickup_items

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| pickup_id | FK pickups | |
| residue_type_id | FK residue_types | |
| bag_count | smallint | |
| declared_weight_kg | decimal(8,2) | |
| notes | text nullable | |

### pickup_attachments

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| pickup_id | FK pickups | |
| type | enum: bags_photo, scale_photo | |
| file_path | string | S3 / storage |
| file_size | int | bytes |
| mime_type | string | |
| uploaded_at | timestamp | |
| uploaded_by_user_id | FK users | |

### pickup_corrections

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| pickup_id | FK pickups | |
| field_corrected | string | "bag_count", "declared_weight_kg" |
| old_value | string | |
| new_value | string | |
| reason | text | |
| requested_by_user_id | FK users | Chofer |
| approved_by_user_id | FK users nullable | Admin |
| status | enum: pending, approved, rejected | |
| approved_at | timestamp nullable | |
| pdf_url | string nullable | PDF hijo encadenado |
| timestamps | | |

### pickup_tags

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| code | string unique | "OP-001-0123" |
| operator_id | FK operators | |
| assigned_to_driver_id | FK drivers nullable | |
| assigned_at | timestamp nullable | |
| pickup_id | FK pickups nullable | Cuando se usa |
| used_at | timestamp nullable | |
| status | enum: issued, assigned, used, lost | |
| timestamps | | |

### pickup_code_sequences (para generar TRQ codes)

| Campo | Tipo | Notas |
|---|---|---|
| operator_id | FK operators | PK compuesta |
| date | date | PK compuesta |
| last_sequence | int default 0 | Lock pesimista al incrementar |

---

## Entidades de dominio — Planta

### receptions

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | |
| pickup_id | FK pickups, unique | Una recepción por Pickup |
| plant_id | FK plants | |
| received_by_user_id | FK users | Operario de turno |
| declared_weight_kg | decimal(8,2) | Copiado del Pickup |
| received_weight_kg | decimal(8,2) | Pesado en planta |
| discrepancy_pct | decimal(5,2) | computed: (received-declared)/declared*100 |
| discrepancy_flagged | boolean default false | |
| discrepancy_notes | text nullable | |
| pickup_tag_code | string | QR escaneado |
| received_at | timestamp | |
| timestamps | | |
| auditable | | |

---

## Catálogos

### residue_types

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique NOT NULL | `HasUuids` server-side — identificador externo en contratos |
| code | string | "A", "B", "C" |
| name | string | "Patogénico Tipo A" |
| description | text nullable | |
| color_code | string | "green", "red", "yellow" |
| hazard_class | string nullable | |
| active | boolean default true | |

### residue_type_mappings

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| residue_type_id | FK residue_types | |
| jurisdiction | enum: nacional, baires_provincia, caba, larioja, otro | |
| external_code | string | Código oficial |
| external_name | string | Nombre oficial |
| regulation_reference | string nullable | "Ley 11.347 art X" |
| active | boolean default true | |

---

## Facturación

### contracts

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | |
| generator_id | FK generators | |
| code | string | "CTR-2026-0042" |
| start_date | date | |
| end_date | date nullable | |
| billing_cycle | enum: per_pickup, monthly, biweekly, threshold | |
| billing_model | enum: per_pickup, per_kg, per_bag, flat_monthly, mixed | |
| currency | string default "ARS" | |
| payment_terms | tinyint | días: 0, 15, 30, 60 |
| status | enum: draft, active, suspended, terminated | |
| notes | text nullable | |
| timestamps | | |
| auditable | | |

### contract_tariffs

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| contract_id | FK contracts | |
| concept | enum: per_pickup, per_kg_typeA, per_kg_typeB, per_kg_typeC, per_bag_typeA, per_bag_typeB, per_bag_typeC, flat_base, surcharge_excess, surcharge_urgent | |
| price | decimal(12,2) | |
| unit | string | visit, kg, bag, month |
| included_quantity | decimal(10,2) nullable | Para abonos con tope |
| tier_from | decimal(10,2) nullable | Para escalonados |
| tier_to | decimal(10,2) nullable | |
| valid_from | date | Versionado temporal |
| valid_until | date nullable | null = vigente |
| active | boolean default true | |

### invoices

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | |
| generator_id | FK generators | |
| contract_id | FK contracts | |
| period_from, period_to | date | Período facturado |
| subtotal | decimal(12,2) | |
| tax_amount | decimal(12,2) | |
| total | decimal(12,2) | |
| status | enum: draft, approved, external_issued, paid, cancelled | |
| external_receipt_number | string nullable | Nro comprobante AFIP cargado manualmente |
| pdf_url | string nullable | |
| approved_by_user_id | FK users nullable | |
| approved_at | timestamp nullable | |
| due_date | date nullable | |
| timestamps | | |
| auditable | | |

---

## Comunicaciones

### notifications

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | |
| recipient_user_id | FK users | |
| type | enum: monthly_report, invoice_issued, troquel_emitted, route_cancelled, pickup_correction_requested, caa_expiring, discrepancy_flagged | |
| subject | string | |
| body | text | |
| attachment_url | string nullable | PDF adjunto |
| sent_via | enum: email, portal, both | |
| sent_at | timestamp nullable | |
| read_at | timestamp nullable | |
| status | enum: queued, sent, failed, read | |
| timestamps | | |

---

## Entidades placeholder (Etapas 4 y 5 — pendiente definición del cliente)

### treatment_batches *(placeholder)*

Pendiente respuesta a P43-P45. En MVP: estado `in_treatment` → `treated` se modela como campo en la Reception o como tabla mínima con solo `status` y `timestamps`.

### final_disposals *(placeholder)*

Pendiente respuesta a P46-P48. En MVP: campo `disposal_type` enum (adoquines, relleno_sanitario, incineracion) + `quantity` en la tabla `treatment_batches` o similar.

---

## Índices críticos

```sql
-- Multi-tenant: todos los queries del dominio filtran por operator_id
CREATE INDEX idx_generators_operator ON generators(operator_id);
CREATE INDEX idx_routes_operator_date ON routes(operator_id, scheduled_at);
CREATE INDEX idx_pickups_operator ON pickups(operator_id);
CREATE INDEX idx_pickups_route ON pickups(route_id);
CREATE INDEX idx_receptions_operator ON receptions(operator_id);
CREATE INDEX idx_invoices_operator_period ON invoices(operator_id, period_from, period_to);
CREATE INDEX idx_pickup_tags_code ON pickup_tags(code);
CREATE INDEX idx_pickup_code_seq ON pickup_code_sequences(operator_id, date);
```

---

## Traits de Laravel

```php
// BelongsToOperator: global scope + auto-set en creating
// Usar en: Generator, Vehicle, Driver, Route, Pickup, Reception, Invoice, Contract, Notification

// HasUuids: UUID generado en server (entidades online)
// HasClientUuid: UUID respetado del cliente (entidades offline: Pickup, PickupItem, PickupAttachment)
```
