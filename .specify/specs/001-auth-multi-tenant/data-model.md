# Data Model — SANA-1 (Auth + multi-tenant + CRUDs base)

> **Phase 1 / Design.** Subset de `docs/01-disenar/data-model.md` acotado a SANA-1, **reconciliado** con
> las resoluciones de `research.md` §G (NC-1…NC-8), §E (reconciliaciones) y los ADRs 0002/0003/0007/0010/
> 0011/0012/0013. Lo que no pertenece a SANA-1 (routes, pickups, receptions, contracts, invoices,
> notifications, placeholders de Etapa 4/5) **no** se incluye acá.
>
> Cuando este modelo difiere del heredado, la diferencia está marcada con **[NC-x]**, **[§E]** o
> **[Gate 1]** y su justificación.

## Convenciones (heredadas de `docs/01-disenar/data-model.md`)

- `id` = `bigint unsigned auto_increment` (interno, no se expone en API) + `uuid char(36) unique`
  (identificador de API). Entidades SANA-1 = **online** → `HasUuids` genera el UUID en el server (ADR-0007).
- `operator_id` = FK a `operators` en toda entidad de dominio multi-tenant (ADR-0003).
- `timestamps` = `created_at`, `updated_at`. `soft delete` = `deleted_at` (REGLA-031, donde se indica).
- `auditable` = integración `owen-it/laravel-auditing`.
- Coordenadas = `DECIMAL(10,7)` WGS84 (REGLA-040). Timestamps = UTC en DB, render en
  `operator.default_timezone`.
- Motor: `ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci` explícito (ADR-0010).

## Alcance de tablas en SANA-1

| Grupo | Tablas |
|---|---|
| Plataforma / identidad | `users`, `operators`, `operator_user`, `user_activation_tokens`, `password_reset_tokens` |
| Autorización (Spatie teams) | `roles`, `permissions`, `model_has_roles`, `model_has_permissions`, `role_has_permissions` |
| Auditoría | `audits` |
| Dominio — Generador | `generators`, `generator_sucursales`, `generator_responsibles` |
| Dominio — Transporte | `vehicles`, `vehicle_residue_type`, `drivers` |
| Dominio — Planta | `plants`, `plant_residue_type` |
| Catálogo | `residue_types` |
| Infra (framework) | `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens` (Sanctum) |

**Fuera de scope SANA-1:** `routes`, `route_templates`, `route_template_stops`, `pickup_requests`,
`pickups`, `pickup_items`, `pickup_attachments`, `pickup_corrections`, `pickup_tags`,
`pickup_code_sequences`, `receptions`, `residue_type_mappings`, `contracts`, `contract_tariffs`,
`invoices`, `notifications`, `treatment_batches`, `final_disposals`. **No** se crea tabla `sessions`
(`SESSION_DRIVER=file`, ADR-0011).

---

## 1. Plataforma / identidad

### users

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | `HasUuids` server-side |
| name | string | |
| email | string unique | unicidad **a nivel sistema** (CA-G-08); no por operador |
| email_verified_at | timestamp nullable | estándar Laravel |
| password | string **nullable** hashed | **[NC-3]** null mientras `pending_activation`; se setea al activar (REGLA-001) |
| status | enum: `active`, `suspended`, **`pending_activation`** | **[NC-3]** tercer valor agregado |
| activated_at | timestamp **nullable** | **[NC-3]** se setea al completar activación |
| last_login_at | timestamp nullable | **[§E]** lo exige el flujo F1; faltaba en el heredado |
| failed_login_attempts | int unsigned default 0 | **[NC-4]** DB-backed (REGLA-004) |
| locked_until | timestamp nullable | **[NC-4]** bloqueo 15 min tras 5 intentos |
| remember_token | string nullable | estándar Laravel |
| timestamps | | |
| soft delete | deleted_at | REGLA-031 |

**Notas de diseño**
- El usuario **no** tiene `operator_id`: su pertenencia a operadores es n:m vía `operator_user`. No usa
  `BelongsToOperator`.
- `status = pending_activation` cubre el edge case §6 "cuenta no activada". Transiciones más abajo.
- `failed_login_attempts` / `locked_until` se resetean en login exitoso. El bloqueo dispara, además, email
  de aviso (flujo F1) — el dato persistido vive acá, el envío es un Job en queue.

### operators (tenant principal)

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| business_name | string | Razón social |
| cuit | string unique | validar dígito verificador |
| caa_number | string nullable | **CAA del Operator** (transportista) — ADR-0013 |
| caa_expires_at | date nullable | vencimiento bloquea operaciones principales (REGLA-042) |
| municipal_license | string nullable | |
| provincial_license | string nullable | |
| default_timezone | string | default `America/Argentina/Buenos_Aires` |
| default_currency | string | default `ARS` |
| logo_url | string nullable | |
| status | enum: `active`, `suspended` | |
| timestamps | | |
| auditable | | |

**Notas de diseño**
- Sin `soft delete` (matchea heredado): los operadores se provisionan por seeder (**[NC-8]**) y no se dan
  de baja desde la app en SANA-1. No hay endpoint de alta de Operator.
- `caa_*` acá = CAA del **transportista/operador** (régimen 1 de ADR-0013).

### operator_user (pivot enriquecido)  **[Gate 1 — adicional]**

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | pivot con columnas extra → modelo propio (`OperatorUser`) |
| operator_id | FK operators | |
| user_id | FK users | |
| joined_at | timestamp | fecha de alta del vínculo |
| status | enum: `active`, `revoked` | `revoked` = el Admin quitó el acceso (H-USER-04) |
| timestamps | | |

- **Unique** `(operator_id, user_id)`.
- Independiente de Spatie: `GET /me/operators` se sirve **solo** de esta tabla (filtrando `status=active`),
  sin depender de `model_has_roles`. El rol por par (usuario, operador) lo resuelve Spatie aparte.
- H-USER-04: al detectar `operator_user.status = revoked` (o ausencia de fila) para el operador activo de la
  sesión, el sistema fuerza logout en el próximo request.

### user_activation_tokens  **[NC-7]**

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| user_id | FK users | |
| token | string unique | hash del token; el valor plano viaja solo en el email |
| expires_at | timestamp | 48 h (REGLA-008) |
| used_at | timestamp nullable | single-use |
| created_at | timestamp | |

- Renovable bajo demanda: `POST /activate/resend` invalida el token anterior (lo marca usado o lo borra) y
  emite uno nuevo. Índice por `user_id`.

### password_reset_tokens (estándar Laravel)  **[NC-7]**

| Campo | Tipo | Notas |
|---|---|---|
| email | string PK | |
| token | string | hash |
| created_at | timestamp nullable | |

- Recuperación: link válido 60 min, single-use (REGLA-007); rate limit 3/hora por email, silencioso
  (REGLA-011) — el rate limit se aplica en el endpoint, no en el schema. Al restablecer, se invalidan
  **todas** las sesiones (REGLA-010).

---

## 2. Autorización — Spatie `laravel-permission` en modo teams  **[NC-1 / ADR-0012]**

`config('permission.teams') = true`. `team_id` se interpreta **siempre** como `operator_id`. Los **roles** y
**permisos** del sistema son globales (`team_id = null`): los 5 roles y el catálogo de permisos se definen una
sola vez en seed. El **scope por (usuario, operador)** vive en los pivots de asignación, que llevan `team_id`.

### roles

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| team_id | bigint unsigned **nullable** | `null` = rol global del sistema (los 5 roles) |
| name | string | `Generador`, `Recolector`, `Operador`, `Administrativo`, `Gerencia` |
| guard_name | string | `web` (Sanctum stateful) |
| timestamps | | |

- **Unique** `(team_id, name, guard_name)` (índice que crea Spatie en teams mode).
- REGLA-021: roles fijos, sin custom. Poblados por `PermissionSeeder` (CA-G-09, idempotente).

### permissions

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| team_id | bigint unsigned nullable | `null` = permiso global |
| name | string | p. ej. `user.create`, `generator.activate`, `pickup.create` |
| guard_name | string | `web` |
| timestamps | | |

- Catálogo en código (`app/Auth/Permissions.php`) + seed (ADR-0002). Sin UI de permisos (REGLA-022).

### model_has_roles  **(lleva `team_id`)**

| Campo | Tipo | Notas |
|---|---|---|
| role_id | FK roles | |
| model_type | string | `App\Models\User` |
| model_id | bigint | = `users.id` |
| **team_id** | bigint unsigned | **= `operator_id`** del par (usuario, operador) |

- **PK** `(team_id, role_id, model_id, model_type)`. Acá vive el "rol por operador": el mismo usuario puede
  ser `Administrativo` con `team_id = A` y `Recolector` con `team_id = B` (REGLA-016).

### model_has_permissions  **(lleva `team_id`)**

| Campo | Tipo | Notas |
|---|---|---|
| permission_id | FK permissions | |
| model_type | string | |
| model_id | bigint | |
| **team_id** | bigint unsigned | = `operator_id` |

- Prácticamente sin uso en SANA-1 (los permisos se asignan **por rol**, no directos al usuario — REGLA-022),
  pero Spatie la crea y la mantenemos.

### role_has_permissions

| Campo | Tipo | Notas |
|---|---|---|
| permission_id | FK permissions | |
| role_id | FK roles | |

- **PK** `(permission_id, role_id)`. Sin `team_id` (la relación rol↔permiso es de definición global).

**Notas de aislamiento**
- `ResolveOperator` llama `setPermissionsTeamId($operator->id)` al resolver el header `X-Operator-Id`, de
  modo que tanto la **asignación** como la **evaluación** (`$user->can(...)`) operan sobre el operador correcto
  (ADR-0012). El cambio de operador activo recarga permisos de forma natural (REGLA-017 / F5).
- El global scope de `BelongsToOperator` **no** aplica a los pivots de Spatie (Spatie filtra por team
  internamente).
- Test obligatorio: rol `Administrativo` en operador A **no** otorga ese rol ni sus permisos en operador B.

---

## 3. Auditoría — `owen-it/laravel-auditing`

### audits

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| user_type | string nullable | `App\Models\User` |
| user_id | bigint nullable | actor |
| event | string | `created`, `updated`, `deleted` (modelos) **o** `login`, `logout`, `password_changed`, `password_reset`, `account_locked`, `operator_switched` (auth) |
| auditable_type | string | ver convención sentinel abajo |
| auditable_id | bigint unsigned | ver convención sentinel abajo |
| old_values | json | |
| new_values | json | |
| url | string nullable | |
| ip_address | string nullable | |
| user_agent | string nullable | |
| tags | string nullable | `auth` para eventos de auth; `master-data` para CRUDs |
| created_at | timestamp | |

**Convención `auditable_type` / `auditable_id` para eventos NO-modelo**  **[Gate 1 — micro-gap 2]**

owen-it audita eventos de modelos Eloquent (`created`/`updated`/`deleted`). Las REGLA-028/030 exigen además
auditar eventos de auth que **no** son cambios de modelo (login, logout, cambio/recuperación de password,
bloqueo por intentos, cambio de operador activo). Se registran como **custom audits** en esta misma tabla,
con esta convención sentinel:

- `auditable_type` = `'auth-event'` (string sentinel, **no** una clase Eloquent). Centraliza el filtrado de
  eventos de sesión/identidad sin crear tabla nueva.
- `auditable_id` = `users.id` del sujeto del evento (el usuario que loguea / cambia password / se bloquea).
  Para eventos sin usuario resuelto (p. ej. login fallido contra email inexistente) → `auditable_id = 0` y el
  email intentado va en `new_values.attempted_email`.
- `event` = uno de: `login`, `login_failed`, `logout`, `password_changed`, `password_reset`,
  `account_locked`, `operator_switched`.
- `tags` = `'auth'`. Permite consultar el log de auth con `Audit::where('tags','auth')` sin mezclarlo con el
  audit de modelos.
- `user_id` (el actor) y `auditable_id` (el sujeto) coinciden salvo cuando un Admin actúa sobre otro usuario
  (p. ej. suspensión, que igualmente queda como `updated` del modelo `User` + opcionalmente custom).

Las REGLA-029 (CRUD de entidades maestras) quedan cubiertas por el trait `Auditable` estándar en
`User`, `Operator`, `Generator`, `GeneratorSucursal`, `GeneratorResponsible`, `Vehicle`, `Driver`, `Plant` (y los modelos marcados `auditable`).

---

## 4. Dominio — Generador

### generators

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | `BelongsToOperator` |
| business_name | string | |
| cuit | string | obligatorio; validar dígito verificador (REGLA-034) |
| category | enum: `hospital`, `clinic`, `lab`, `office`, `pharmacy`, `vet`, `other` | |
| size | enum: `large`, `medium`, `small` | |
| sector | enum: `public`, `private` | |
| opds_registration | string nullable | |
| municipal_license | string nullable | CABA |
| sisa_code | string nullable | sector salud |
| caa_number | string nullable | **CAA del Generator** (régimen 2 de ADR-0013) |
| caa_issued_at | date nullable | **[NC-2]** emisión |
| caa_expires_at | date nullable | **[NC-2]** vigente requerido para `prospect → active` (REGLA-035) |
| status | enum: `prospect`, `active`, `suspended`, `inactive` | |
| status_changed_at | timestamp nullable | |
| status_reason | text nullable | |
| notes | text nullable | |
| timestamps | | |
| soft delete | deleted_at | REGLA-031 / REGLA-032 (no eliminar con Pickups recientes — validación en SANA-4) |
| auditable | | |

- **Unicidad de CUIT a nivel sistema** (H-ADMIN-05: "CUIT que ya existe en cualquier operador"). El índice
  unique de CUIT **no** se limita por `operator_id`. Se verifica antes del alta cross-operador (bypass de
  scope explícito en el Service).
- **[NC-2]** columnas `caa_*` agregadas (espejo de `operators` + `caa_issued_at`). Doble régimen: el CAA de acá
  habilita la **firma de troqueles del Generador**, no las operaciones del Operator.

### generator_sucursales

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| generator_id | FK generators | |
| **operator_id** | FK operators | **[Gate 1 — denormalizado]** para `BelongsToOperator` sin join a `generators` |
| alias | string | "Sede Central", "Anexo Florida" |
| address_street | string | |
| address_number | string | |
| address_apartment | string nullable | |
| address_city | string | |
| address_province | string | |
| address_postal_code | string | |
| latitude | decimal(10,7) | REGLA-040 |
| longitude | decimal(10,7) | |
| phone | string nullable | |
| contact_email | string nullable | |
| business_hours | json nullable | `{lun:"8-17", sab:"8-12"}` |
| pickup_window | string nullable | "8-12" |
| special_instructions | text nullable | |
| jurisdiction | enum: `nacional`, `baires_provincia`, `caba`, `larioja`, `otro` | |
| active | boolean default true | |
| timestamps | | |
| soft delete | deleted_at | REGLA-031 |

- **[Gate 1]** `operator_id` denormalizado: se setea automáticamente desde `generator.operator_id` en
  `creating`. Permite que los listados multi-tenant filtren directo sin join, y que un cambio de
  `generator_id` no rompa el aislamiento. El Service garantiza la coherencia `sucursal.operator_id ==
  generator.operator_id`.

### generator_responsibles

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| sucursal_id | FK generator_sucursales | **[NC-5]** cuelga de **Sucursal**, no de Generator |
| **operator_id** | FK operators | **[Gate 1 — denormalizado]** para multi-tenant directo |
| name | string | |
| dni | string | |
| role | string nullable | "Jefe de Residuos", "Enfermero a cargo" |
| phone | string nullable | |
| email | string nullable | |
| active | boolean default true | desactivar ≠ borrar (no invalida troqueles firmados) |
| timestamps | | |

- **[NC-5]** REGLA-035 reformulada: para activar un Generator (`prospect → active`) se requiere **al menos un
  `generator_responsibles.active = true` en alguna sucursal del Generator** + CAA del Generator vigente. Solo
  los `active` aparecen como firmantes (consumido por SANA-4).
- **[Gate 1]** `operator_id` denormalizado, seteado desde `sucursal.operator_id` en `creating`.

---

## 5. Dominio — Transporte

### vehicles

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | `BelongsToOperator` |
| plate | string | patente argentina válida; unique por operador |
| brand | string | |
| model | string | |
| year | smallint | |
| vehicle_type | enum: `pickup`, `truck_small`, `truck_medium`, `truck_large` | |
| max_capacity_kg | decimal(8,2) | |
| allowed_states | json | `["solid","liquid"]` — **[§E]** estado físico; convive con el pivot |
| caa_number | string nullable | vencimiento bloquea asignación a Route (validación en SANA-3) |
| caa_expires_at | date nullable | |
| insurance_expires_at | date nullable | REGLA-039 |
| vtv_expires_at | date nullable | |
| status | enum: `active`, `in_maintenance`, `retired` | |
| notes | text nullable | |
| timestamps | | |
| soft delete | deleted_at | REGLA-031 |
| auditable | | |

- **Unique** `(operator_id, plate)`. Vencimientos se **capturan** en SANA-1; la validación de no-asignación
  vive en SANA-3.

### vehicle_residue_type (pivot M:N)

| Campo | Tipo | Notas |
|---|---|---|
| vehicle_id | FK vehicles | |
| residue_type_id | FK residue_types | |

- **PK** `(vehicle_id, residue_type_id)`. Tipos de residuo que el vehículo puede transportar (H-ADMIN-09).

### drivers

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| user_id | FK users | 1:1 con un User de rol Recolector **dentro del operador activo** (REGLA-037; unique compuesto `(operator_id, user_id)` — un user puede ser driver en N operadores, ver ADR-0014) |
| operator_id | FK operators | `BelongsToOperator` |
| first_name | string | |
| last_name | string | |
| dni | string | |
| phone | string nullable | |
| license_number | string | |
| license_class | string | B1, C, D2, etc. |
| license_expires_at | date | vencida → no asignable a Route (validación en SANA-3) |
| hazardous_training_cert | string nullable | |
| hazardous_training_expires_at | date nullable | |
| preferred_zone | string nullable | |
| weekly_days_off | json | `[0,6]` = dom y sáb |
| status | enum: `active`, `on_leave`, `inactive` | |
| notes | text nullable | |
| timestamps | | |
| soft delete | deleted_at | REGLA-031 / baja requiere sin Rutas activas (validación en SANA-3) |
| auditable | | |

- El alta de Chofer **crea o vincula** un `User` con rol `Recolector` (H-ADMIN-08). El rol se asigna en el
  team del operador activo (Spatie teams).

---

## 6. Dominio — Planta

### plants

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | |
| operator_id | FK operators | `BelongsToOperator` |
| name | string | "Planta La Rioja" |
| address_street | string | |
| address_number | string | |
| address_city | string | |
| address_province | string | |
| latitude | decimal(10,7) | REGLA-040 |
| longitude | decimal(10,7) | |
| active | boolean default true | |
| timestamps | | |
| soft delete | deleted_at | **[§E/REGLA-031]** agregado: la baja de Planta es lógica y requiere sin recepciones activas (H-ADMIN-10) |

- **[§E]** El heredado no marcaba `soft delete` en `plants`; se agrega por REGLA-031 y porque H-ADMIN-10
  describe baja con verificación. Coordenadas con 7 decimales (REGLA-040).

### plant_residue_type (pivot M:N)  **[Gate 1 — micro-gap 1]**

| Campo | Tipo | Notas |
|---|---|---|
| plant_id | FK plants | |
| residue_type_id | FK residue_types | |

- **PK** `(plant_id, residue_type_id)`. Tipos de residuo que la planta puede **tratar** (H-ADMIN-10). Espejo
  de `vehicle_residue_type`. No estaba en el heredado ni en los NC de research; se agrega para cubrir
  H-ADMIN-10. La validación de compatibilidad en recepción vive en SANA-5; acá solo se captura.

---

## 7. Catálogo

### residue_types  (compartido, sin `operator_id`)

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique NOT NULL | `HasUuids` server-side — identificador externo en API (contratos usan `residue_type_uuids`) |
| code | string | "A", "B", "C" |
| name | string | "Patogénico Tipo A" |
| description | text nullable | |
| color_code | string | "green", "red", "yellow" |
| hazard_class | string nullable | |
| active | boolean default true | |

- Catálogo **compartido** entre operadores → **no** lleva `operator_id` ni `BelongsToOperator` (ADR-0003:
  catálogos compartidos no pasan por el middleware de operador). Read-only en SANA-1, poblado por
  `ResidueTypeSeeder`. `residue_type_mappings` (mapeo jurisdiccional) queda **fuera** de SANA-1.

---

## 8. Máquinas de estado

### users.status

```
pending_activation ──(activación con token válido, set password)──▶ active
active ──(suspender, user.suspend)──▶ suspended
suspended ──(reactivar)──▶ active
```
- En `pending_activation`: login devuelve mensaje específico (edge case §6) y `password` es null.
- En `suspended`: login devuelve mensaje **genérico** (no revela el estado, edge case §6); sesiones activas
  invalidadas en el primer request (CA-G-05).

### generators.status

```
prospect ──(activar: ≥1 responsible.active en alguna sucursal + CAA Generator vigente)──▶ active
active ⇄ suspended
active/suspended ──▶ inactive
```
- Transición `prospect → active` validada por `GeneratorService` (REGLA-035 reformulada, [NC-5]). Rechazo con
  código de error específico si falta responsible o el CAA está vencido (H-ADMIN-06).

### operator_user.status

```
active ──(Admin quita acceso)──▶ revoked
```
- `revoked` (o ausencia de fila) en el operador activo de la sesión → logout forzado en el próximo request
  (H-USER-04).

---

## 9. Reglas de validación (resumen, fuente de tests)

| Regla | Validación | Dónde |
|---|---|---|
| REGLA-001/003 | password hash; mínimo 8 chars, sin más complejidad | FormRequest + cast `hashed` |
| REGLA-034 | CUIT con dígito verificador | Rule custom `Cuit` (generators + operators) |
| H-ADMIN-09 | patente formato argentino | Rule custom `Plate` |
| REGLA-040 | coordenadas `DECIMAL(10,7)` | migración + FormRequest |
| CA-G-08 | email unique a nivel sistema bajo concurrencia | índice unique DB + manejo 422/ofrecer vínculo (REGLA-027) |
| REGLA-035 | `prospect→active` requiere responsible.active + CAA Generator vigente | `GeneratorService` |
| REGLA-037 | Driver 1:1 con User Recolector dentro del operador (1:N global) | índice unique compuesto `drivers.(operator_id, user_id)` (`idx_drivers_operator_user`); ver ADR-0014 |
| REGLA-016/020 | rol por (usuario, operador) | Spatie teams (`team_id = operator_id`) |

---

## 10. Multi-tenant — uso de `BelongsToOperator`

| Modelo | `BelongsToOperator` | `operator_id` | Nota |
|---|---|---|---|
| Generator | ✅ | directo | |
| GeneratorSucursal | ✅ | **denormalizado** [Gate 1] | seteado desde generator en `creating` |
| GeneratorResponsible | ✅ | **denormalizado** [Gate 1] | seteado desde sucursal en `creating` |
| Vehicle | ✅ | directo | |
| Driver | ✅ | directo | |
| Plant | ✅ | directo | |
| User | ❌ | — | pertenencia n:m vía `operator_user` |
| Operator | ❌ | — | es el tenant |
| ResidueType | ❌ | — | catálogo compartido |
| Spatie pivots | ❌ | — | filtrado por `team_id` interno de Spatie |

`ResolveOperator` (middleware): lee `X-Operator-Id` → valida `operator_user` (status `active`) → bindea el
operador activo en el container → `setPermissionsTeamId(operator_id)`. Sin pertenencia → 403. CA-G-06: el
`operator_id` se persiste **automáticamente** en `creating`, nunca lo provee el código de aplicación.

---

## 11. Índices críticos (SANA-1)

```sql
-- unicidad / identidad
ALTER TABLE users            ADD UNIQUE idx_users_email (email);
ALTER TABLE operators        ADD UNIQUE idx_operators_cuit (cuit);
ALTER TABLE generators       ADD UNIQUE idx_generators_cuit (cuit);          -- a nivel sistema
ALTER TABLE vehicles         ADD UNIQUE idx_vehicles_operator_plate (operator_id, plate);
ALTER TABLE drivers          ADD UNIQUE idx_drivers_user (user_id);
ALTER TABLE operator_user    ADD UNIQUE idx_operator_user (operator_id, user_id);

-- multi-tenant (filtrado por operador)
CREATE INDEX idx_generators_operator      ON generators(operator_id);
CREATE INDEX idx_sucursales_operator      ON generator_sucursales(operator_id);   -- [Gate 1] denormalizado
CREATE INDEX idx_responsibles_operator    ON generator_responsibles(operator_id); -- [Gate 1] denormalizado
CREATE INDEX idx_responsibles_sucursal    ON generator_responsibles(sucursal_id);
CREATE INDEX idx_vehicles_operator        ON vehicles(operator_id);
CREATE INDEX idx_drivers_operator         ON drivers(operator_id);
CREATE INDEX idx_plants_operator          ON plants(operator_id);

-- auth
CREATE INDEX idx_activation_tokens_user   ON user_activation_tokens(user_id);
CREATE INDEX idx_audits_tags              ON audits(tags);                         -- consultar log de auth
CREATE INDEX idx_audits_auditable         ON audits(auditable_type, auditable_id);
```

---

## 12. Traits de Laravel

```php
// app/Models/Concerns/BelongsToOperator.php
//   global scope por operador activo + auto-set operator_id en creating (CA-G-06/07)
//   usar en: Generator, GeneratorSucursal, GeneratorResponsible, Vehicle, Driver, Plant

// HasUuids (Laravel) — UUID generado en server (todas las entidades SANA-1 son online, ADR-0007)

// OwenIt\Auditing\Auditable — en: User, Operator, Generator, GeneratorSucursal,
//   GeneratorResponsible, Vehicle, Driver, Plant
//   + custom audits para eventos de auth (sentinel 'auth-event', §3)
```
