# Contracts — Plants (Plantas de tratamiento)

Bounded context: gestión de plantas del operador.
Todos los endpoints requieren `resolve.operator`. El `operator_id` se infiere del middleware,
nunca viaja en el body.

---

### GET /plants

**Middleware:** `[sanctum:sanctum, resolve.operator, can:plant.view]`
**Request:** sin body. Query params opcionales:

| Param | Tipo | Descripción |
|---|---|---|
| `active` | boolean | Filtro `active = true/false` |
| `search` | string | Búsqueda por `name` o ciudad |
| `per_page` | int | Default 20, máx 100 |
| `page` | int | Default 1 |

**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "name": "string",
      "address_city": "string",
      "address_province": "string",
      "latitude": "decimal(10,7)",
      "longitude": "decimal(10,7)",
      "active": "boolean",
      "residue_types_count": "integer"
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
| 403 | Sin permiso `plant.view` |

---

### POST /plants

**Middleware:** `[sanctum:sanctum, resolve.operator, can:plant.create]`
**Request:**
```json
{
  "name": "string (required)",
  "address_street": "string (required)",
  "address_number": "string (required)",
  "address_city": "string (required)",
  "address_province": "string (required)",
  "latitude": "decimal(10,7) (required — REGLA-040)",
  "longitude": "decimal(10,7) (required — REGLA-040)",
  "residue_type_uuids": "array of uuid (optional)",
  "active": "boolean (optional, default true)"
}
```
**Response 201:**
```json
{
  "data": {
    "uuid": "string",
    "name": "string",
    "address_street": "string",
    "address_city": "string",
    "address_province": "string",
    "latitude": "decimal(10,7)",
    "longitude": "decimal(10,7)",
    "active": true,
    "residue_types": [
      { "uuid": "string", "code": "string", "name": "string" }
    ],
    "created_at": "datetime"
  },
  "message": "Planta registrada."
}
```
> `operator_id` seteado automáticamente (CA-G-06).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `plant.create` |
| 422 | Coordenadas inválidas o fuera de rango |
| 422 | `residue_type_uuids` con UUIDs no existentes |
| 422 | Otros campos inválidos |

---

### GET /plants/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:plant.view]`
**Request:** sin body
**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "name": "string",
    "address_street": "string",
    "address_number": "string",
    "address_city": "string",
    "address_province": "string",
    "latitude": "decimal(10,7)",
    "longitude": "decimal(10,7)",
    "active": "boolean",
    "residue_types": [
      { "uuid": "string", "code": "string", "name": "string" }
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
| 403 | Sin permiso `plant.view` |
| 404 | No existe en el operador activo |

---

### PATCH /plants/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:plant.update]`
**Request:** mismos campos que POST (todos opcionales).
**Response 200:**
```json
{
  "data": { "...campos actualizados..." },
  "message": "Planta actualizada."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `plant.update` |
| 404 | No existe en el operador activo |
| 422 | Datos inválidos |

---

### DELETE /plants/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:plant.delete]`
**Request:** sin body
**Response 200:**
```json
{
  "message": "Planta dada de baja."
}
```
> Soft delete (REGLA-031). Validar sin recepciones activas asignadas (H-ADMIN-10; verificación
> completa en SANA-5).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `plant.delete` |
| 404 | No existe en el operador activo |
| 422 | Tiene recepciones activas — `code: "has_active_receptions"` |

---

### PUT /plants/{uuid}/residue-types

**Middleware:** `[sanctum:sanctum, resolve.operator, can:plant.update]`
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
> Operación sync (reemplaza el pivot `plant_residue_type` completo).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `plant.update` |
| 404 | No existe en el operador activo |
| 422 | UUIDs no válidos en catálogo `residue_types` |
