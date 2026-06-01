# Tasks — SANA-1 (Auth + multi-tenant + CRUDs base)

**Feature**: `001-auth-multi-tenant` | **Branch**: `feature/SANA-1-auth-multi-tenant`
**Fuentes**: `plan.md`, `data-model.md`, `contracts/` (8 archivos), `spec.md`, `constitution.md`
**Fase**: Phase 2 — Task generation

---

## Convenciones

- `[P]` = tarea paralelizable con otras del mismo grupo (sin dependencia de datos entre sí)
- `[BLOQ: Txx]` = no iniciar hasta que Txx esté completa
- Cada tarea termina cuando: código escrito + Pint pasa + tests pasan (si aplica)
- `operator_id` nunca en request body — se infiere siempre del middleware `ResolveOperator`
- Todos los recursos usan UUID como identificador en API (nunca `id` interno)

## Deuda explícita (fuera de SANA-1)

> **SANA-2 — Endpoint revocación per-operador** (GAP-3, diferido):
> Agregar `POST /users/{uuid}/revoke-operator` que setea `operator_user.status = revoked`.
> El middleware `ResolveOperator` ya detecta el estado `revoked` y fuerza logout (H-USER-04
> cubierto defensivamente). En SANA-1 el estado `revoked` solo puede setearse via DB/seeder.

---

## T00 — Foundation (prerequisito de todo)

> Bloquea T01–T11. Completar en su totalidad antes de avanzar.

### T00-A — Catálogo de permisos
**Archivo**: `app/Auth/Permissions.php`

Clase con constantes para todos los permisos del sistema. Incluye los de SANA-1 y los citados explícitamente en spec.md para otros roles (CA-G-09: seed idempotente):

```
// Usuarios
USER_VIEW, USER_CREATE, USER_UPDATE, USER_SUSPEND

// Generators
GENERATOR_VIEW, GENERATOR_CREATE, GENERATOR_UPDATE,
GENERATOR_DELETE, GENERATOR_ACTIVATE

// Fleet
VEHICLE_VIEW, VEHICLE_CREATE, VEHICLE_UPDATE, VEHICLE_DELETE
DRIVER_VIEW, DRIVER_CREATE, DRIVER_UPDATE, DRIVER_DELETE

// Plants
PLANT_VIEW, PLANT_CREATE, PLANT_UPDATE, PLANT_DELETE

// Recolector (SANA-3/4 prep)
ROUTE_VIEW_OWN, PICKUP_CREATE, PICKUP_COMPLETE

// Operador de planta (SANA-5 prep)
RECEPTION_CREATE, RECEPTION_RECONCILE

// Gerencia (SANA-7/8 prep)
DASHBOARD_VIEW, REPORT_VIEW_ALL

// Generador (SANA-9 prep)
TROQUEL_VIEW, REPORT_VIEW
```

### T00-B — Trait BelongsToOperator
**Archivo**: `app/Models/Concerns/BelongsToOperator.php`

- Global scope: filtra por `operator_id` del operador activo (bindeado en container por `ResolveOperator`)
- Event `creating`: auto-set `operator_id` desde el operador activo — nunca desde el request (CA-G-06)
- Sin `BelongsToOperator` el modelo no necesita el scope (User, Operator, ResidueType)
- Test: crear entidad sin setear `operator_id` explícitamente → queda seteado automáticamente

### T00-C — Middleware ResolveOperator
**Archivo**: `app/Http/Middleware/ResolveOperator.php`

Lógica:
1. Lee header `X-Operator-Id` (UUID del operador)
2. Busca `Operator` por uuid (sin scope de operador)
3. Verifica `operator_user` donde `user_id = auth()->id()` y `operator_id = $operator->id` y `status = active`
4. Si no existe la fila o `status = revoked` → 403 `code: "operator_access_denied"`
5. Bindea `$operator` en el container: `app()->instance(Operator::class, $operator)`
6. Llama `setPermissionsTeamId($operator->id)` (Spatie teams mode, ADR-0012)
7. Si falta el header `X-Operator-Id` → 400 `code: "operator_header_missing"`

Registro en `bootstrap/app.php` como middleware con alias `resolve.operator`.

### T00-D — Configuración Spatie teams mode
**Archivo**: `config/permission.php`

```php
'teams' => true,
'team_foreign_key' => 'team_id',
```

Publicar config con `php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider"` si no existe.

### T00-E — Estructura de rutas (`routes/api.php`)
**Archivo**: `routes/api.php`

Definir los 3 grupos de middleware con prefijo `/api/v1`:

```php
// Públicos (throttle only)
Route::prefix('v1')->group(function () { ... });

// Auth sin operador [sanctum:sanctum]
Route::prefix('v1')->middleware(['auth:sanctum'])->group(function () { ... });

// Auth con operador [sanctum:sanctum, resolve.operator, can:X]
Route::prefix('v1')->middleware(['auth:sanctum', 'resolve.operator'])->group(function () { ... });
```

> Las rutas concretas se agregan en cada tarea T04–T09.

---

## T01 — Migrations [BLOQ: T00]

> Orden estricto por dependencias FK. Usar `php artisan make:migration`.
> Nunca modificar migraciones ya ejecutadas (constitución). Motor explícito: InnoDB utf8mb4_unicode_ci.

### T01-A — `residue_types`
Sin FK. Primera en correr.

Campos: `id`, `uuid char(36) unique not null`, `code string unique`, `name string`,
`description text nullable`, `color_code string`, `hazard_class string nullable`,
`active boolean default true`, `timestamps`.

### T01-B — `operators` [P]
Sin FK de dominio (es el tenant raíz).

Campos según data-model §1: `id`, `uuid`, `business_name`, `cuit unique`, `caa_number nullable`,
`caa_expires_at date nullable`, `municipal_license nullable`, `provincial_license nullable`,
`default_timezone string default 'America/Argentina/Buenos_Aires'`, `default_currency string default 'ARS'`,
`logo_url nullable`, `status enum('active','suspended')`, `timestamps`.

### T01-C — `users` (extender base Laravel)
Depende de: nada (tabla base ya existe en skeleton).

Verificar si la migración base de Laravel 12 incluye la tabla `users`. Si ya existe, crear
**nueva migración de alteración** (`add_sana_fields_to_users_table`) que agregue:
`status enum('active','suspended','pending_activation') default 'pending_activation'`,
`activated_at timestamp nullable`, `last_login_at timestamp nullable`,
`failed_login_attempts int unsigned default 0`, `locked_until timestamp nullable`.

Si no existe (fresh install), crear la migración completa con todos los campos del data-model §1.

### T01-D — `user_activation_tokens` [BLOQ: T01-C]

Campos: `id`, `user_id FK users`, `token string unique`, `expires_at timestamp`,
`used_at timestamp nullable`, `created_at timestamp`.
Índice: `idx_activation_tokens_user ON user_activation_tokens(user_id)`.

### T01-E — `password_reset_tokens`
Verificar si ya existe en skeleton Laravel 12. Si existe, no crear. Si no, crear con campos estándar Laravel:
`email string PK`, `token string`, `created_at timestamp nullable`.

### T01-F — `operator_user` [BLOQ: T01-B, T01-C]

Campos: `id`, `operator_id FK operators`, `user_id FK users`, `joined_at timestamp`,
`status enum('active','revoked')`, `timestamps`.
Índice unique: `idx_operator_user (operator_id, user_id)`.

### T01-G — Spatie laravel-permission tables [BLOQ: T01-B]

Publicar migraciones de Spatie: `php artisan vendor:publish --provider="Spatie\Permission\PermissionServiceProvider" --tag="permission-migrations"`.

Verificar que las tablas generadas incluyen `team_id` (Spatie teams mode genera columna `team_id` en
`roles`, `permissions`, `model_has_roles`, `model_has_permissions`).
No modificar las migraciones publicadas.

### T01-H — `generators` [BLOQ: T01-B]

Campos según data-model §4: `id`, `uuid`, `operator_id FK operators`, `business_name`,
`cuit string`, `category enum(...)`, `size enum(...)`, `sector enum(...)`,
`opds_registration nullable`, `municipal_license nullable`, `sisa_code nullable`,
`caa_number nullable`, `caa_issued_at date nullable`, `caa_expires_at date nullable`,
`status enum('prospect','active','suspended','inactive')`,
`status_changed_at timestamp nullable`, `status_reason text nullable`, `notes text nullable`,
`timestamps`, `softDeletes`.

Índices: `idx_generators_cuit (cuit)` unique a nivel sistema (sin `operator_id`),
`idx_generators_operator (operator_id)`.

### T01-I — `generator_sucursales` [BLOQ: T01-H]

Campos según data-model §4: `id`, `uuid`, `generator_id FK generators`,
`operator_id FK operators` (denormalizado), `alias`, `address_street`, `address_number`,
`address_apartment nullable`, `address_city`, `address_province`, `address_postal_code`,
`latitude decimal(10,7)`, `longitude decimal(10,7)`, `phone nullable`, `contact_email nullable`,
`business_hours json nullable`, `pickup_window nullable`, `special_instructions text nullable`,
`jurisdiction enum('nacional','baires_provincia','caba','larioja','otro')`,
`active boolean default true`, `timestamps`, `softDeletes`.

Índices: `idx_sucursales_operator (operator_id)`.

### T01-J — `generator_responsibles` [BLOQ: T01-I]

Campos: `id`, `uuid`, `sucursal_id FK generator_sucursales`, `operator_id FK operators` (denormalizado),
`name`, `dni`, `role nullable`, `phone nullable`, `email nullable`, `active boolean default true`,
`timestamps`.

> Sin `deleted_at` — baja lógica por `active = false` (GAP-2 resuelto).

Índices: `idx_responsibles_operator (operator_id)`, `idx_responsibles_sucursal (sucursal_id)`.

### T01-K — `vehicles` + `vehicle_residue_type` [BLOQ: T01-B, T01-A]

`vehicles`: `id`, `uuid`, `operator_id FK operators`, `plate string`, `brand`, `model`, `year smallint`,
`vehicle_type enum('pickup','truck_small','truck_medium','truck_large')`,
`max_capacity_kg decimal(8,2)`, `allowed_states json nullable`,
`caa_number nullable`, `caa_expires_at date nullable`,
`insurance_expires_at date nullable`, `vtv_expires_at date nullable`,
`status enum('active','in_maintenance','retired')`, `notes text nullable`,
`timestamps`, `softDeletes`.

Índice unique: `idx_vehicles_operator_plate (operator_id, plate)`.
Índice: `idx_vehicles_operator (operator_id)`.

`vehicle_residue_type`: `vehicle_id FK vehicles`, `residue_type_id FK residue_types`.
PK compuesta: `(vehicle_id, residue_type_id)`.

### T01-L — `drivers` [BLOQ: T01-B, T01-C]

Campos: `id`, `uuid`, `user_id FK users unique`, `operator_id FK operators`,
`first_name`, `last_name`, `dni`, `phone nullable`, `license_number`, `license_class`,
`license_expires_at date`, `hazardous_training_cert nullable`,
`hazardous_training_expires_at date nullable`, `preferred_zone nullable`,
`weekly_days_off json`, `status enum('active','on_leave','inactive')`,
`notes text nullable`, `timestamps`, `softDeletes`.

Índice unique: `idx_drivers_user (user_id)`.
Índice: `idx_drivers_operator (operator_id)`.

### T01-M — `plants` + `plant_residue_type` [BLOQ: T01-B, T01-A]

`plants`: `id`, `uuid`, `operator_id FK operators`, `name`, `address_street`, `address_number`,
`address_city`, `address_province`, `latitude decimal(10,7)`, `longitude decimal(10,7)`,
`active boolean default true`, `timestamps`, `softDeletes`.

Índice: `idx_plants_operator (operator_id)`.

`plant_residue_type`: `plant_id FK plants`, `residue_type_id FK residue_types`.
PK compuesta: `(plant_id, residue_type_id)`.

### T01-N — Infra jobs (verificar skeleton) [P]

Verificar si las tablas `jobs`, `job_batches`, `failed_jobs`, `personal_access_tokens` ya existen
en el skeleton de Laravel 12. Si faltan, publicar:
```bash
php artisan queue:table
php artisan queue:batches-table
php artisan queue:failed-table
php artisan vendor:publish --provider="Laravel\Sanctum\SanctumServiceProvider"
```

Índice para audits (owen-it ya crea la tabla via migration publish):
```bash
php artisan vendor:publish --provider="OwenIt\Auditing\AuditingServiceProvider" --tag="migrations"
```
Verificar que la migración de `audits` incluye el campo `tags`.
Si no, crear migración de alteración para agregar `tags string nullable` + índice `idx_audits_tags`.

> **Estado (V16 / sesión T01-N):** Cerrado.
> - Infra jobs/sanctum: verificada — `jobs`/`job_batches`/`failed_jobs` por skeleton (`0001_01_01_000002`), `personal_access_tokens` por Sanctum publicada. Sin acción de código.
> - Tabla `audits`: creada — owen-it/laravel-auditing 14.0.3 (ADR-0015), schema default + `tags` presente + índice `idx_audits_tags`. Commit `b6c891b`.
> - Trait `Auditable` sobre las 8 entidades: NO incluido acá — corresponde a T03 (ADR-0015, T03-G/H/K). La tabla es infra de T01; el trait es comportamiento de T03.

---

## T02 — Seeders [BLOQ: T01 completo]

> Corren en orden. `DatabaseSeeder` orquesta. Todos idempotentes (`firstOrCreate` / `updateOrCreate`).

### T02-A — `PermissionSeeder`
**Archivo**: `database/seeders/PermissionSeeder.php`

1. Crear los permisos de `Permissions.php` con `Permission::firstOrCreate(['name' => ..., 'guard_name' => 'web'])`.
2. Crear los 5 roles con `Role::firstOrCreate(['name' => ..., 'guard_name' => 'web'])` (sin `team_id` → globales).
3. Asignar permisos a roles:

| Rol | Permisos |
|---|---|
| `Administrativo` | todos los de SANA-1: `user.*`, `generator.*`, `vehicle.*`, `driver.*`, `plant.*` |
| `Recolector` | `route.view_own`, `pickup.create`, `pickup.complete` |
| `Operador` | `reception.create`, `reception.reconcile` |
| `Gerencia` | `dashboard.view`, `report.view_all` |
| `Generador` | `troquel.view`, `report.view` |

4. Crear además el rol GLOBAL `super-admin` (`roles.team_id = null`, **sin permisos asignados**):
   el `Gate::before` le concede todos los permisos (decisión B, commit `b874613`). No figura en
   la matriz porque no se modela por permisos enumerados. (Implementado en `db8fcd6`; los 5 roles
   de negocio de la matriz quedan pendientes de siembra, ver reporte del ciclo 2b.)

### T02-B — `OperatorSeeder` [P]
**Archivo**: `database/seeders/OperatorSeeder.php`

Crear mínimo 2 operadores (necesarios para tests de aislamiento multi-tenant):
- `Operador A S.A.` — CUIT `30-71234567-4`, `status = active`
- `Operador B S.A.` — CUIT `30-71234568-2`, `status = active`

Idempotente por CUIT.

### T02-C — `ResidueTypeSeeder` [P]
**Archivo**: `database/seeders/ResidueTypeSeeder.php`

Catálogo base de tipos de residuo (A, B, C + categorías patogénicas). Idempotente por `code`.

### T02-D — `SuperAdminSeeder` [BLOQ: T02-A, T02-B]
**Archivo**: `database/seeders/SuperAdminSeeder.php`

> **Reconciliado con la decisión B (super-admin GLOBAL)** — commits `b874613` (Gate::before)
> y `db8fcd6` (seeders). Supersede la versión previa (admin `Administrativo` con password
> hardcodeada `'password'`), que quedó stale y era **peligrosa**: por la decisión B nunca se
> siembra una password por default.

1. Crear el `User` super-admin: email desde `config('sana.superadmin_email')` (fallback
   documentado `superadmin@sana.local`); **password desde la env `SANA_SUPERADMIN_PASSWORD`
   con FAIL-FAST** — si no está, el seeder LANZA y NO siembra (nunca password por default).
   Se hashea con bcrypt (cast `hashed` de `User`). `status = active`, `activated_at = now()`.
2. Asignar el rol GLOBAL `super-admin` (`roles.team_id = null`). Como `model_has_roles.team_id`
   es NOT NULL (parte de la PK), la asignación se **ancla al primer operator** (Operador A); el
   `Gate::before` (decisión B) concede todos los permisos al super-admin de forma
   team-independiente, por lo que el ancla del pivot es irrelevante para la autorización.

Idempotente por email. Envuelto en `withoutAuditing()`.

> Nota: el vínculo `operator_user` del super-admin (paso 2 de la versión previa) NO se siembra
> en este ciclo; queda pendiente si se requiere membresía explícita para `ResolveOperator`.

### T02-E — `DatabaseSeeder`
**Archivo**: `database/seeders/DatabaseSeeder.php`

Orden de llamada:
```php
$this->call([
    PermissionSeeder::class,
    OperatorSeeder::class,
    ResidueTypeSeeder::class,
    SuperAdminSeeder::class,
]);
```

---

## T03 — Models [BLOQ: T01 completo]

> Todos los modelos son paralelizables entre sí `[P]`. Leerlos en orden: trait primero, luego modelos que lo usan.

### T03-A — `ResidueType` [P]
**Archivo**: `app/Models/ResidueType.php`

`HasUuids`, sin `BelongsToOperator`, sin soft delete.
Relaciones: `vehicles()` (BelongsToMany), `plants()` (BelongsToMany).

### T03-B — `Operator` [P]
**Archivo**: `app/Models/Operator.php`

`HasUuids`, `Auditable` (owen-it), sin `BelongsToOperator` (es el tenant).
Casts: `caa_expires_at → date`.
Relaciones: `users()` (BelongsToMany via operator_user), `generators()`, `vehicles()`, `drivers()`, `plants()`.
Appended: `caa_expired` → `bool` calculado (`caa_expires_at < today`).

### T03-C — `User` [P]
**Archivo**: `app/Models/User.php`

`HasUuids`, `HasRoles` (Spatie), `Auditable` (owen-it), sin `BelongsToOperator`.
Casts: `password → hashed`, `status → string`, `activated_at → datetime`, `locked_until → datetime`, `last_login_at → datetime`.
Relaciones: `operators()` (BelongsToMany via `operator_user`, withPivot `status, joined_at`), `activationTokens()`, `driver()` (HasOne).
Scope: `scopeForOperator($query, $operatorId)` — filtra usuarios activos del operador.

### T03-D — `OperatorUser` [P]
**Archivo**: `app/Models/OperatorUser.php`

Modelo propio del pivot (tabla `operator_user`).
`protected $table = 'operator_user'`.
Relaciones: `operator()`, `user()`.
Casts: `joined_at → datetime`.

### T03-E — `UserActivationToken` [P]
**Archivo**: `app/Models/UserActivationToken.php`

Relación: `user()`.
Casts: `expires_at → datetime`, `used_at → datetime`.
Scope: `scopeValid($query)` → `used_at IS NULL AND expires_at > now()`.

### T03-F — `Generator` [P]
**Archivo**: `app/Models/Generator.php`

`HasUuids`, `BelongsToOperator`, `SoftDeletes`, `Auditable`.
Casts: `caa_issued_at → date`, `caa_expires_at → date`, `status_changed_at → datetime`.
Relaciones: `sucursales()` (HasMany), `operator()`.
Appended: `caa_expired`.
Scope: `scopeByStatus($query, $status)`.

### T03-G — `GeneratorSucursal` [P]
**Archivo**: `app/Models/GeneratorSucursal.php`

`HasUuids`, `BelongsToOperator`, `SoftDeletes`, `Auditable`.
Event `creating`: auto-set `operator_id` desde `generator->operator_id`.
Relaciones: `generator()`, `responsibles()` (HasMany), `operator()`.
Casts: `business_hours → array`, `latitude/longitude → decimal`.

### T03-H — `GeneratorResponsible` [P]
**Archivo**: `app/Models/GeneratorResponsible.php`

`HasUuids`, `BelongsToOperator`, `Auditable`. Sin `SoftDeletes` (baja lógica por `active`, GAP-2; Auditable y SoftDeletes son independientes).
Event `creating`: auto-set `operator_id` desde `sucursal->operator_id`.
Relaciones: `sucursal()`, `operator()`.
Scope: `scopeActive($query)` → `where('active', true)`.

### T03-I — `Vehicle` [P]
**Archivo**: `app/Models/Vehicle.php`

`HasUuids`, `BelongsToOperator`, `SoftDeletes`, `Auditable`.
Casts: `allowed_states → array`, `caa_expires_at → date`, `insurance_expires_at → date`, `vtv_expires_at → date`.
Relaciones: `operator()`, `residueTypes()` (BelongsToMany via `vehicle_residue_type`).
Appended: `caa_expired`.

### T03-J — `Driver` [P]
**Archivo**: `app/Models/Driver.php`

`HasUuids`, `BelongsToOperator`, `SoftDeletes`, `Auditable`.
Casts: `license_expires_at → date`, `weekly_days_off → array`.
Relaciones: `user()` (BelongsTo, 1:1 dentro del operador — la relación Eloquent no cambia; cambia la semántica del unique, ver ADR-0014), `operator()`.
Appended: `license_expired`.

### T03-K — `Plant` [P]
**Arquivo**: `app/Models/Plant.php`

`HasUuids`, `BelongsToOperator`, `SoftDeletes`, `Auditable`.
Relaciones: `operator()`, `residueTypes()` (BelongsToMany via `plant_residue_type`).

---

## T04 — Auth [BLOQ: T00, T01-C/D/E, T02, T03-C/E]

### T04-A — Services de auth [P entre sí]

**`app/Services/Auth/LockoutService.php`**
- `increment(User $user): void` — incrementa `failed_login_attempts`, si llega a 5 setea `locked_until = now()->addMinutes(15)`, encola `AccountLockedNotification`
- `isLocked(User $user): bool` — verifica `locked_until > now()`
- `reset(User $user): void` — setea `failed_login_attempts = 0`, `locked_until = null`
- Test unitario requerido: todos los umbrales (T11-A)

**`app/Services/Auth/ActivationService.php`**
- `generate(User $user): UserActivationToken` — invalida token anterior, crea nuevo con TTL 48h (REGLA-008), encola `ActivationNotification`
- `validate(string $token): UserActivationToken` — busca token válido (no usado, no expirado); lanza excepción si inválido
- `consume(UserActivationToken $token, string $password): User` — DB::transaction: setea `users.password`, `status = active`, `activated_at = now()`, marca token como `used_at = now()`
- Test unitario requerido (T11-B)

**`app/Services/Auth/PasswordService.php`**
- `sendResetLink(string $email): void` — rate limit 3/hora silencioso (REGLA-011); si email existe, usa `Password::sendResetLink()`; respuesta siempre igual
- `reset(array $credentials): void` — `DB::transaction`: `Password::reset()`, invalida **todas** las sesiones (REGLA-010), audita `password_reset`
- `change(User $user, string $current, string $new): void` — verifica `current` con `Hash::check`, verifica `new !== current` (REGLA-012), actualiza password, invalida **otras** sesiones (REGLA-009), audita `password_changed`
- Test unitario parcial (T11 — happy path + REGLA-012)

**`app/Services/Auth/AuthService.php`**
- `attempt(string $email, string $password, Request $request): User` — flujo: buscar user, chequear `LockoutService::isLocked`, validar credenciales (si falla → `LockoutService::increment`, auditar `login_failed`), si ok → `LockoutService::reset`, setea `last_login_at`, audita `login`, retorna User
- Edge cases: `pending_activation` → lanzar `AccountNotActivatedException`; `suspended` → lanzar `InvalidCredentialsException` (mismo mensaje que credenciales incorrectas, REGLA-005)
- `logout(Request $request): void` — `$request->session()->invalidate()`, audita `logout`

### T04-B — Custom audit helper
**Archivo**: `app/Services/Auth/AuthAuditService.php` (o método en `AuthService`)

Helper para registrar custom audits en tabla `audits` con sentinel `auth-event`:
```php
Audit::create([
    'event' => $event,          // 'login', 'logout', 'login_failed', etc.
    'auditable_type' => 'auth-event',
    'auditable_id' => $userId ?? 0,
    'user_id' => $userId,
    'new_values' => $context,   // ['attempted_email' => ...] para login_failed sin user
    'tags' => 'auth',
    'ip_address' => request()->ip(),
    'user_agent' => request()->userAgent(),
    'url' => request()->url(),
]);
```

### T04-C — Notifications [P]
**Archivos**: `app/Notifications/` (no existe `app/Mail/`)

- `ActivationNotification` — link de activación con token plano (48h)
- `PasswordResetNotification` — link de recuperación (TTL lo maneja el broker)
- `AccountLockedNotification` — aviso de bloqueo con `locked_until`

Notifications SÍNCRONAS (sin Jobs/queue). Decisión consciente V20: aceptable para MVP
(mail driver=log, volumen bajo). RIESGO a revisar antes de SMTP en prod: el envío bloquea
el request HTTP; si el SMTP está lento/caído, el endpoint (ej. forgot-password) espera o da
timeout. Si se adopta SMTP, evaluar `ShouldQueue` (queue driver=database por ADR-0021, no
requiere Redis).

**Convenciones y deuda de T04-C (decisión V20)**:
- PATHS SPA (contrato para T08): activación → `{frontend_url}/activar?token=PLANO`; reset → `{frontend_url}/restablecer-password?token=PLANO&email=EMAIL`. Las vistas de T08 DEBEN honrar estos paths (español, homogéneo). No hay ruta API equivalente: los links van al front, no al back.
- Mismatch env key frontend_url: Laravel 12 trae `app.frontend_url => env('FRONTEND_URL')` por default. El proyecto usa `APP_FRONTEND_URL` (.env.example, quickstart.md:12). `config/app.php` sobrescribe el binding para leer `APP_FRONTEND_URL` (default `sanafront.local`). Confirmar en deploy que `APP_FRONTEND_URL` esté seteado (no `FRONTEND_URL`), o los links salen al default.

### T04-D — FormRequests de auth [P]
**Archivos**: `app/Http/Requests/Auth/`

- `LoginRequest` — `email required|email`, `password required|string`
- `ForgotPasswordRequest` — `email required|email`
- `ResetPasswordRequest` — `token required`, `email required|email`, `password required|min:8|confirmed`
- `ActivateAccountRequest` — `token required`, `password required|min:8|confirmed`
- `ResendActivationRequest` — `email required|email`

**Deuda doc (GAP-1, decisión V20)**: `ResetPasswordRequest` valida `email` con formato (regla `email`), pero el contrato `auth.md` (POST /reset-password, líneas ~131-134) NO lo especifica. El Request supera el contrato a propósito. Reconciliar `auth.md` sumando "formato de email" al endpoint `POST /reset-password`.

**Deuda doc (GAP-2+3, decisión V20)**: `tasks.md` diverge de lo implementado en T04-D:
- GAP-2 — `LoginRequest` (tasks.md:491) dice `email required|email`, pero se implementó `required|string` SIN formato, a propósito (anti-enumeración, REGLA-005). NO "corregir" el código a `email`: rompería REGLA-005 (hay test que lo pinea: "email mal formado pasa"). Reconciliar tasks.md:491 a `required|string`.
- GAP-3 — La tabla de FormRequests no menciona `password_confirmation: required` explícito, presente en `ResetPasswordRequest` y `ActivateAccountRequest` (error en clave propia para el envelope `{message, errors:{campo:[]}}`). Reconciliar tasks.md sumando esa regla a ambos requests.

### T04-E — AuthController + rutas
**Archivo**: `app/Http/Controllers/Api/Auth/AuthController.php`

7 métodos: `csrfCookie`, `login`, `logout`, `forgotPassword`, `resetPassword`, `activate`, `resendActivation`.

Cada método: delega al Service correspondiente, devuelve Resource o respuesta simple.
El controller NO tiene lógica de negocio.

Agregar rutas en `routes/api.php` (grupo público + logout en sanctum):
```
GET  /sanctum/csrf-cookie  → AuthController@csrfCookie
POST /login                → AuthController@login
POST /logout               → AuthController@logout      [sanctum]
POST /forgot-password      → AuthController@forgotPassword
POST /reset-password       → AuthController@resetPassword
POST /activate             → AuthController@activate
POST /activate/resend      → AuthController@resendActivation
```

---

## T05 — Account [BLOQ: T00, T03-B/C]

### T05-A — OperatorContextService
**Archivo**: `app/Services/Identity/OperatorContextService.php`

- `getOperatorsForUser(User $user): Collection` — `operator_user` where `user_id = $user->id` and `status = active`, con eager load de `operator`, ordenado por `business_name`. Calcula `caa_expired` en memoria.

### T05-B — Resources [P]
- `app/Http/Resources/UserResource.php` — campos de `GET /me`
- `app/Http/Resources/OperatorResource.php` — campos de `GET /me/operators` (incluye `caa_expired` calculado)

### T05-C — AccountController + rutas
**Archivo**: `app/Http/Controllers/Api/Account/AccountController.php`

3 métodos: `me`, `operators`, `changePassword`.

Rutas en grupo `[sanctum]`:
```
GET   /me            → AccountController@me
GET   /me/operators  → AccountController@operators
PATCH /me/password   → AccountController@changePassword
```

---

## T06 — Users [BLOQ: T00, T02-A, T03-C/D/E]

### T06-A — UserService
**Archivo**: `app/Services/Identity/UserService.php`

- `list(int $operatorId, array $filters): LengthAwarePaginator`
- `create(array $data, Operator $operator): User` — DB::transaction: crea User (`status = pending_activation`, `password = null`), crea `operator_user` (status `active`), asigna rol en `team_id = $operator->id` (Spatie), encola `ActivationService::generate` → mail
- `update(User $user, array $data): User` — actualiza `name`; si cambia `role`, revoca rol anterior en el operador activo y asigna el nuevo (Spatie teams)
- `suspend(User $user): void` — setea `status = suspended`, audita `updated`
- `reactivate(User $user): void` — setea `status = active`, audita `updated`
- `resendActivation(User $user): void` — verifica `status = pending_activation`, llama `ActivationService::generate`

Edge case `create`: si email ya existe → lanzar `EmailExistsException` con `existing_user_uuid` (REGLA-027, 409 en el controller).

### T06-B — FormRequests [P]
- `CreateUserRequest` — `name required`, `email required|email|unique:users`, `role required|in:[5 roles]`
- `UpdateUserRequest` — `name sometimes|string`, `role sometimes|in:[5 roles]`

### T06-C — UserResource (extendida)
**Archivo**: `app/Http/Resources/UserResource.php`

Incluir `role` (rol del usuario en el operador activo), `joined_at`, campos base.

### T06-D — UserController + rutas
**Archivo**: `app/Http/Controllers/Api/Users/UserController.php`

7 métodos: `index`, `store`, `show`, `update`, `suspend`, `reactivate`, `resendActivation`.

Rutas en grupo `[sanctum, resolve.operator]`:
```
GET    /users                          can:user.view
POST   /users                          can:user.create
GET    /users/{uuid}                   can:user.view
PATCH  /users/{uuid}                   can:user.update
POST   /users/{uuid}/suspend           can:user.suspend
POST   /users/{uuid}/reactivate        can:user.suspend
POST   /users/{uuid}/resend-activation can:user.create
```

---

## T07 — Generators [BLOQ: T00, T03-F/G/H]

### T07-A — Services [P entre sí]

**`app/Services/MasterData/GeneratorService.php`**
- `list`, `create`, `update`, `softDelete` (REGLA-031/032)
- `activate(Generator $generator): void` — REGLA-035: verifica `≥1 responsible.active` en alguna sucursal del generator + `caa_expires_at > today`; si falla → lanzar excepción con `code`; si ok → `status = active`, `status_changed_at = now()`
- Validación CUIT cross-operador en `create` (bypass del scope global, H-ADMIN-05)

**`app/Services/MasterData/SucursalService.php`**
- `list(Generator $generator)`, `create(Generator $generator, array $data)`, `update`, `softDelete`
- `operator_id` seteado automáticamente por el modelo (T03-G) — el Service no lo provee

**`app/Services/MasterData/ResponsibleService.php`**
- `list(GeneratorSucursal $sucursal)`, `create`, `update`
- `deactivate(GeneratorResponsible $responsible): void` — setea `active = false`, retorna el model; NO usa soft delete (GAP-2)
- El endpoint `DELETE /responsibles/{uuid}` → llama `deactivate()` → devuelve 204

### T07-B — FormRequests [P]
- `CreateGeneratorRequest`, `UpdateGeneratorRequest`, `ActivateGeneratorRequest`
- `CreateSucursalRequest`, `UpdateSucursalRequest`
- `CreateResponsibleRequest`, `UpdateResponsibleRequest`

Validaciones clave:
- `CreateGeneratorRequest`: Rule custom `Cuit` (dígito verificador, REGLA-034)
- `CreateSucursalRequest`: `latitude|decimal:7`, `longitude|decimal:7`, `jurisdiction|in:[enum]`

### T07-C — Rule `Cuit`
**Archivo**: `app/Rules/Cuit.php`

Validación del dígito verificador argentino. Reutilizable en `CreateGeneratorRequest` y en el seeder de operators.

### T07-D — Resources [P]
- `GeneratorResource`, `SucursalResource`, `ResponsibleResource`

### T07-E — Controllers + rutas
**Archivos**: `app/Http/Controllers/Api/Generators/`

- `GeneratorController` — `index`, `store`, `show`, `update`, `destroy`, `activate`
- `SucursalController` — `index`, `store`, `show`, `update`, `destroy`
- `ResponsibleController` — `index`, `store`, `show`, `update`, `destroy`

Rutas en grupo `[sanctum, resolve.operator]`:
```
GET    /generators                              can:generator.view
POST   /generators                              can:generator.create
GET    /generators/{uuid}                       can:generator.view
PATCH  /generators/{uuid}                       can:generator.update
DELETE /generators/{uuid}                       can:generator.delete
POST   /generators/{uuid}/activate              can:generator.activate
GET    /generators/{uuid}/sucursales            can:generator.view
POST   /generators/{uuid}/sucursales            can:generator.update
GET    /sucursales/{uuid}                       can:generator.view
PATCH  /sucursales/{uuid}                       can:generator.update
DELETE /sucursales/{uuid}                       can:generator.delete
GET    /sucursales/{uuid}/responsibles          can:generator.view
POST   /sucursales/{uuid}/responsibles          can:generator.update
GET    /responsibles/{uuid}                     can:generator.view
PATCH  /responsibles/{uuid}                     can:generator.update
DELETE /responsibles/{uuid}                     can:generator.update   ← 204, setea active=false
```

---

## T08 — Fleet [BLOQ: T00, T03-I/J, T03-A]

### T08-A — Services [P entre sí]

**`app/Services/MasterData/VehicleService.php`**
- `list`, `create`, `update`, `softDelete`
- `syncResidueTypes(Vehicle $vehicle, array $uuids): void` — resuelve UUIDs a IDs, sync del pivot `vehicle_residue_type`

**`app/Services/MasterData/DriverService.php`**
- `list`, `create`, `update`, `softDelete`
- `create`: edge cases de vinculación de User:
  1. Email nuevo → crea User (`status = pending_activation`), encola activation mail, crea Driver vinculado
  2. Email existe con rol Recolector y NO es driver del operador activo → vincula User existente al Driver del operador activo (REGLA-037; un user puede ser driver en operadores distintos, ver ADR-0014)
  3. Email existe con rol distinto → lanzar `UserNotRecolectorException` (`code: "user_not_recolector"`)
  4. Email existe ya vinculado a otro Driver **del operador activo** → lanzar `UserAlreadyDriverException` (`code: "user_already_driver"`). Si está vinculado a Drivers de OTROS operadores, vincular al nuevo (caso 2 generalizado, ver ADR-0014).
  Todo en `DB::transaction`.

### T08-B — Rule `Plate`
**Archivo**: `app/Rules/Plate.php`

Formato patente argentina válido: viejo (ABC 123) y nuevo (AB 123 CD). Requerido por H-ADMIN-09.

### T08-C — FormRequests [P]
- `CreateVehicleRequest` (incluye Rule `Plate`), `UpdateVehicleRequest`, `SyncResidueTypesRequest`
- `CreateDriverRequest`, `UpdateDriverRequest`

### T08-D — Resources [P]
- `VehicleResource` (incluye `residue_types` como array), `DriverResource`

### T08-E — Controllers + rutas
**Archivos**: `app/Http/Controllers/Api/Fleet/`

- `VehicleController` — `index`, `store`, `show`, `update`, `destroy`, `syncResidueTypes`
- `DriverController` — `index`, `store`, `show`, `update`, `destroy`

Rutas en grupo `[sanctum, resolve.operator]`:
```
GET    /vehicles                        can:vehicle.view
POST   /vehicles                        can:vehicle.create
GET    /vehicles/{uuid}                 can:vehicle.view
PATCH  /vehicles/{uuid}                 can:vehicle.update
DELETE /vehicles/{uuid}                 can:vehicle.delete
PUT    /vehicles/{uuid}/residue-types   can:vehicle.update   ← PUT (sync completo)
GET    /drivers                         can:driver.view
POST   /drivers                         can:driver.create
GET    /drivers/{uuid}                  can:driver.view
PATCH  /drivers/{uuid}                  can:driver.update
DELETE /drivers/{uuid}                  can:driver.delete
```

---

## T09 — Plants + Catalogs [BLOQ: T00, T03-K, T03-A]

### T09-A — Services [P]

**`app/Services/MasterData/PlantService.php`**
- `list`, `create`, `update`, `softDelete`
- `syncResidueTypes(Plant $plant, array $uuids): void`

### T09-B — FormRequests [P]
- `CreatePlantRequest` (`latitude|decimal:7`, `longitude|decimal:7`), `UpdatePlantRequest`, `SyncResidueTypesRequest`

### T09-C — Resources [P]
- `PlantResource` (con `residue_types`), `ResidueTypeResource`

### T09-D — Controllers + rutas
**Archivos**: `app/Http/Controllers/Api/`

- `Plants/PlantController` — `index`, `store`, `show`, `update`, `destroy`, `syncResidueTypes`
- `Catalogs/ResidueTypeController` — `index`

Rutas:
```
# Grupo [sanctum, resolve.operator]
GET    /plants                          can:plant.view
POST   /plants                          can:plant.create
GET    /plants/{uuid}                   can:plant.view
PATCH  /plants/{uuid}                   can:plant.update
DELETE /plants/{uuid}                   can:plant.delete
PUT    /plants/{uuid}/residue-types     can:plant.update    ← PUT (sync completo)

# Grupo [sanctum] — sin resolve.operator (catálogo compartido)
GET    /residue-types                   (solo auth)
```

---

## T10 — Tests Feature [BLOQ: T04–T09]

> Constitución Art. IV: sin tests la tarea no está terminada.
> Cada test: `RefreshDatabase`, factories, `actingAs`.

### T10-A — AuthTest [P]
**Archivo**: `tests/Feature/Auth/AuthTest.php`

- Login exitoso → 200 + cookie
- Login con credenciales inválidas → 401 genérico (REGLA-005)
- 5 intentos fallidos → 6to intento → 401 con `locked_until` (REGLA-004)
- Login con cuenta `pending_activation` → 401 + `code: account_not_activated`
- Login con cuenta `suspended` → 401 genérico (no revela estado, REGLA-005)
- Logout → 200, sesión invalidada
- Forgot password → 200 siempre (exista o no el email, REGLA-006)
- Reset password con token inválido → 422
- Reset password válido → 200, todas las sesiones invalidadas (REGLA-010)
- Activate con token válido → 200, `status = active`
- Activate con token expirado → 422
- Resend activation → 200 siempre

### T10-B — AccountTest [P]
**Archivo**: `tests/Feature/Account/AccountTest.php`

- `GET /me` autenticado → 200 con datos correctos
- `GET /me` sin auth → 401
- `GET /me/operators` → lista solo operadores activos del usuario
- `PATCH /me/password` — happy path → 200, otras sesiones invalidadas (REGLA-009)
- `PATCH /me/password` — password actual incorrecta → 422 `wrong_current_password`
- `PATCH /me/password` — nueva == actual → 422 `same_password` (REGLA-012)

### T10-C — UserTest [P]
**Archivo**: `tests/Feature/Users/UserTest.php`

- CRUD completo — happy path por endpoint
- `POST /users` — email duplicado → 409 con `existing_user_uuid`
- `POST /users/{uuid}/suspend` → 200, usuario no puede loguearse
- `POST /users/{uuid}/reactivate` → 200
- Sin auth → 401 en todos
- Sin permiso → 403 en todos (CA-G-02)
- Usuario de otro operador → 404 (CA-G-01)

### T10-D — GeneratorTest [P]
**Archivo**: `tests/Feature/Generators/GeneratorTest.php`

- CRUD Generator — happy path
- CUIT con dígito verificador inválido → 422 `invalid_cuit`
- CUIT duplicado cross-operador → 409 `cuit_exists`
- Activate sin responsible activo → 422 `no_active_responsible`
- Activate con CAA expirado → 422 `caa_expired_or_missing`
- Activate con responsible + CAA vigente → 200 `status: active`
- CRUD Sucursal — happy path
- CRUD Responsible — happy path
- `DELETE /responsibles/{uuid}` → 204, `active = false` (sin deleted_at)
- Sin permiso → 403; sin auth → 401; otro operador → 404

### T10-E — FleetTest [P]
**Archivo**: `tests/Feature/Fleet/FleetTest.php`

- CRUD Vehicle — happy path
- Patente inválida → 422 `invalid_plate`
- Patente duplicada en mismo operador → 409 `plate_exists`
- `PUT /vehicles/{uuid}/residue-types` — sync completo (agrega y elimina del pivot)
- CRUD Driver — happy path (crea User nuevo con `pending_activation`)
- Driver con email de usuario existente con rol Recolector → vincula (happy path)
- Driver con email de usuario con rol distinto → 422 `user_not_recolector`
- Driver con email ya vinculado a otro Driver **del mismo operador** → 409 `user_already_driver`
- Sin permiso → 403; otro operador → 404

### T10-F — PlantTest [P]
**Archivo**: `tests/Feature/Plants/PlantTest.php`

- CRUD Plant — happy path
- `PUT /plants/{uuid}/residue-types` — sync
- Sin permiso → 403; otro operador → 404

### T10-G — MultiTenantIsolationTest
**Archivo**: `tests/Feature/MultiTenantIsolationTest.php`

Test transversal crítico (CA-G-01/07). Para cada recurso (generators, vehicles, drivers, plants):
- Usuario del Operador A con `X-Operator-Id` del Operador B → 403 (si no pertenece) o lista vacía / 404 (si pertenece pero el recurso es de A)
- UUID conocido de recurso del Operador A + header del Operador B → 404 en GET/PATCH/DELETE
- CA-G-06: crear entidad con `X-Operator-Id` del Operador A → `operator_id` en DB = Operador A (nunca del body)

### T10-H — PermissionsTest
**Archivo**: `tests/Feature/PermissionsTest.php`

Test transversal (CA-G-02/03). Para cada endpoint que cambia estado:
- Sin cookie de sesión → 401
- Con sesión, sin permiso requerido → 403 (no 404)
- Con sesión + permiso correcto → 2xx

---

## T11 — Tests Unit [P con T10]

### T11-A — LockoutServiceTest
**Archivo**: `tests/Unit/Auth/LockoutServiceTest.php`

- Primer intento fallido → `failed_login_attempts = 1`, sin bloqueo
- Cuarto intento → `failed_login_attempts = 4`, sin bloqueo
- Quinto intento → `locked_until = now + 15min`, encola `AccountLockedMail`
- Login exitoso → reset completo (`failed_login_attempts = 0`, `locked_until = null`)
- `isLocked` con `locked_until` en pasado → false (bloqueo expirado)

### T11-B — ActivationServiceTest
**Archivo**: `tests/Unit/Auth/ActivationServiceTest.php`

- `generate` → crea token, invalida el anterior (si existía)
- `validate` con token válido → retorna token
- `validate` con token expirado → excepción
- `validate` con token usado → excepción
- `consume` → `user.status = active`, `activated_at` seteado, `user.password` hasheado, token marcado `used_at`

### T11-C — GeneratorServiceTest
**Archivo**: `tests/Unit/MasterData/GeneratorServiceTest.php`

- `activate` con responsible activo + CAA vigente → `status = active`
- `activate` sin responsible activo → excepción `no_active_responsible`
- `activate` con CAA null → excepción `caa_expired_or_missing`
- `activate` con CAA expirado (fecha pasada) → excepción `caa_expired_or_missing`
- `activate` desde estado `active` (no `prospect`) → excepción `invalid_status_transition`

### T11-D — DriverServiceTest
**Archivo**: `tests/Unit/MasterData/DriverServiceTest.php`

- Email nuevo → User creado con `pending_activation`, Driver vinculado
- Email existente con rol Recolector → Driver vinculado al User existente
- Email existente con rol distinto → excepción `user_not_recolector`
- Email ya vinculado a otro Driver **del mismo operador** → excepción `user_already_driver`

---

## Resumen de archivos a crear

| Grupo | Archivos nuevos estimados |
|---|---|
| T00 Foundation | 4 |
| T01 Migrations | ~15 (verificar cuáles ya existen en skeleton) |
| T02 Seeders | 5 |
| T03 Models | 11 |
| T04 Auth | ~15 (services, requests, mails, controller) |
| T05 Account | 5 |
| T06 Users | 6 |
| T07 Generators | ~12 (services, requests, resources, controllers) |
| T08 Fleet | ~10 |
| T09 Plants + Catalogs | 7 |
| T10 Tests Feature | 8 |
| T11 Tests Unit | 4 |
| **Total estimado** | **~102 archivos** |
