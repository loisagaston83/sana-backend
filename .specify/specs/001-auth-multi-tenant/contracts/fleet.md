# Contracts — Fleet (Vehículos y Choferes)

Bounded context: gestión de la flota del operador.
Todos los endpoints requieren `resolve.operator`. El `operator_id` se infiere del middleware,
nunca viaja en el body.

---

## Vehicles

### GET /vehicles

**Middleware:** `[sanctum:sanctum, resolve.operator, can:vehicle.view]`
**Request:** sin body. Query params opcionales:

| Param | Tipo | Descripción |
|---|---|---|
| `status` | string | `active`, `in_maintenance`, `retired` |
| `search` | string | Búsqueda por `plate` o `brand` |
| `per_page` | int | Default 20, máx 100 |
| `page` | int | Default 1 |

**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "plate": "string",
      "brand": "string",
      "model": "string",
      "year": "integer",
      "vehicle_type": "pickup | truck_small | truck_medium | truck_large",
      "max_capacity_kg": "decimal",
      "status": "active | in_maintenance | retired",
      "caa_expires_at": "date | null",
      "caa_expired": "boolean",
      "insurance_expires_at": "date | null",
      "vtv_expires_at": "date | null"
    }
  ],
  "meta": {
    "current_page": "integer",
    "per_page": "integer",
    "total": "integer",
    "last_page": "integer"
  }
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `vehicle.view` |

---

### POST /vehicles

**Middleware:** `[sanctum:sanctum, resolve.operator, can:vehicle.create]`
**Request:**
```json
{
  "plate": "string (required, formato patente argentina — REGLA H-ADMIN-09)",
  "brand": "string (required)",
  "model": "string (required)",
  "year": "integer (required)",
  "vehicle_type": "string (required — pickup | truck_small | truck_medium | truck_large)",
  "max_capacity_kg": "decimal (required)",
  "allowed_states": "array of strings (optional — ['solid','liquid','both'])",
  "caa_number": "string (optional)",
  "caa_expires_at": "date (optional)",
  "insurance_expires_at": "date (optional)",
  "vtv_expires_at": "date (optional)",
  "notes": "string (optional)",
  "residue_type_uuids": "array of uuid (optional — tipos de residuo autorizados)"
}
```
**Response 201:**
```json
{
  "data": {
    "uuid": "string",
    "plate": "string",
    "brand": "string",
    "model": "string",
    "year": "integer",
    "vehicle_type": "string",
    "max_capacity_kg": "decimal",
    "status": "active",
    "caa_expires_at": "date | null",
    "insurance_expires_at": "date | null",
    "vtv_expires_at": "date | null",
    "residue_types": ["uuid", "..."],
    "created_at": "datetime"
  },
  "message": "Vehículo registrado."
}
```
> `operator_id` seteado automáticamente (CA-G-06). Unique `(operator_id, plate)`.

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `vehicle.create` |
| 409 | Patente ya existe en este operador — `code: "plate_exists"` |
| 422 | Formato de patente inválido — `code: "invalid_plate"` |
| 422 | `residue_type_uuids` con UUIDs no existentes en catálogo |
| 422 | Otros campos inválidos |

---

### GET /vehicles/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:vehicle.view]`
**Request:** sin body
**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "plate": "string",
    "brand": "string",
    "model": "string",
    "year": "integer",
    "vehicle_type": "string",
    "max_capacity_kg": "decimal",
    "allowed_states": "array",
    "caa_number": "string | null",
    "caa_expires_at": "date | null",
    "caa_expired": "boolean",
    "insurance_expires_at": "date | null",
    "vtv_expires_at": "date | null",
    "status": "string",
    "notes": "string | null",
    "residue_types": [
      {
        "uuid": "string",
        "code": "string",
        "name": "string"
      }
    ],
    "created_at": "datetime",
    "updated_at": "datetime"
  }
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `vehicle.view` |
| 404 | No existe en el operador activo |

---

### PATCH /vehicles/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:vehicle.update]`
**Request:** mismos campos que POST (todos opcionales). `plate` no editable.
**Response 200:**
```json
{
  "data": { "...campos actualizados..." },
  "message": "Vehículo actualizado."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `vehicle.update` |
| 404 | No existe en el operador activo |
| 422 | Datos inválidos |

---

### DELETE /vehicles/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:vehicle.delete]`
**Request:** sin body
**Response 200:**
```json
{
  "message": "Vehículo dado de baja."
}
```
> Soft delete (REGLA-031). Validar sin Rutas activas (REGLA-032; verificación completa en SANA-3).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `vehicle.delete` |
| 404 | No existe en el operador activo |
| 422 | Tiene relaciones activas — `code: "has_active_relations"` |

---

### PUT /vehicles/{uuid}/residue-types

**Middleware:** `[sanctum:sanctum, resolve.operator, can:vehicle.update]`
**Request:**
```json
{
  "residue_type_uuids": "array of uuid (required — reemplaza el set completo)"
}
```
**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "residue_types": [
      { "uuid": "string", "code": "string", "name": "string" }
    ]
  },
  "message": "Tipos de residuo actualizados."
}
```
> Operación sync (reemplaza el pivot `vehicle_residue_type` completo).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `vehicle.update` |
| 404 | No existe en el operador activo |
| 422 | UUIDs no válidos en catálogo `residue_types` |

---

## Drivers

### GET /drivers

**Middleware:** `[sanctum:sanctum, resolve.operator, can:driver.view]`
**Request:** sin body. Query params opcionales:

| Param | Tipo | Descripción |
|---|---|---|
| `status` | string | `active`, `on_leave`, `inactive` |
| `search` | string | Búsqueda por nombre, DNI o `license_number` |
| `per_page` | int | Default 20, máx 100 |
| `page` | int | Default 1 |

**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "first_name": "string",
      "last_name": "string",
      "dni": "string",
      "license_number": "string",
      "license_class": "string",
      "license_expires_at": "date",
      "license_expired": "boolean",
      "status": "active | on_leave | inactive",
      "user_uuid": "string"
    }
  ],
  "meta": {
    "current_page": "integer",
    "per_page": "integer",
    "total": "integer",
    "last_page": "integer"
  }
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `driver.view` |

---

### POST /drivers

**Middleware:** `[sanctum:sanctum, resolve.operator, can:driver.create]`
**Request:**
```json
{
  "first_name": "string (required)",
  "last_name": "string (required)",
  "dni": "string (required)",
  "phone": "string (optional)",
  "license_number": "string (required)",
  "license_class": "string (required — B1, C, D2, etc.)",
  "license_expires_at": "date (required)",
  "hazardous_training_cert": "string (optional)",
  "hazardous_training_expires_at": "date (optional)",
  "preferred_zone": "string (optional)",
  "weekly_days_off": "array of integers (optional — [0,6] = dom,sáb)",
  "user_email": "string (required — email del User Recolector a crear o vincular)"
}
```
> `user_email`: si el email ya existe en el sistema con rol `Recolector`, se vincula el User existente
> al Chofer del operador activo (1:1 dentro del operador, REGLA-037; un user puede ser Chofer en N operadores, ver ADR-0014). Si no existe, se crea el User con `status = pending_activation` y se
> envía email de activación.

**Response 201:**
```json
{
  "data": {
    "uuid": "string",
    "first_name": "string",
    "last_name": "string",
    "dni": "string",
    "license_number": "string",
    "license_class": "string",
    "license_expires_at": "date",
    "status": "active",
    "user_uuid": "string",
    "user_status": "active | pending_activation",
    "created_at": "datetime"
  },
  "message": "Chofer registrado."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `driver.create` |
| 409 | `user_email` ya vinculado a otro Chofer **del operador activo** — `code: "user_already_driver"` (REGLA-037) |
| 422 | Datos inválidos |

---

### GET /drivers/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:driver.view]`
**Request:** sin body
**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "first_name": "string",
    "last_name": "string",
    "dni": "string",
    "phone": "string | null",
    "license_number": "string",
    "license_class": "string",
    "license_expires_at": "date",
    "license_expired": "boolean",
    "hazardous_training_cert": "string | null",
    "hazardous_training_expires_at": "date | null",
    "preferred_zone": "string | null",
    "weekly_days_off": "array",
    "status": "string",
    "notes": "string | null",
    "user_uuid": "string",
    "created_at": "datetime",
    "updated_at": "datetime"
  }
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `driver.view` |
| 404 | No existe en el operador activo |

---

### PATCH /drivers/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:driver.update]`
**Request:** mismos campos que POST excepto `user_email` (no editable).
**Response 200:**
```json
{
  "data": { "...campos actualizados..." },
  "message": "Chofer actualizado."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `driver.update` |
| 404 | No existe en el operador activo |
| 422 | Datos inválidos |

---

### DELETE /drivers/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:driver.delete]`
**Request:** sin body
**Response 200:**
```json
{
  "message": "Chofer dado de baja."
}
```
> Soft delete (REGLA-031). Validar sin Rutas activas asignadas (H-ADMIN-08; verificación completa
> en SANA-3).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `driver.delete` |
| 404 | No existe en el operador activo |
| 422 | Tiene rutas activas — `code: "has_active_routes"` |
