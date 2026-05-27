# Contracts — Generators (Generadores, Sucursales, Responsables)

Bounded context: jerarquía Generator → GeneratorSucursal → GeneratorResponsible.
Todos los endpoints requieren `resolve.operator`. El `operator_id` se infiere del middleware,
nunca viaja en el body.

---

## Generators

### GET /generators

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.view]`
**Request:** sin body. Query params opcionales:

| Param | Tipo | Descripción |
|---|---|---|
| `status` | string | `prospect`, `active`, `suspended`, `inactive` |
| `search` | string | Búsqueda por `business_name` o `cuit` |
| `per_page` | int | Default 20, máx 100 |
| `page` | int | Default 1 |

**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "business_name": "string",
      "cuit": "string",
      "category": "hospital | clinic | lab | office | pharmacy | vet | other",
      "size": "large | medium | small",
      "status": "prospect | active | suspended | inactive",
      "caa_number": "string | null",
      "caa_expires_at": "date | null",
      "caa_expired": "boolean",
      "created_at": "datetime"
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
| 403 | Sin permiso `generator.view` |

---

### POST /generators

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.create]`
**Request:**
```json
{
  "business_name": "string (required)",
  "cuit": "string (required, formato CUIT argentino con dígito verificador — REGLA-034)",
  "category": "string (required — hospital | clinic | lab | office | pharmacy | vet | other)",
  "size": "string (required — large | medium | small)",
  "sector": "string (required — public | private)",
  "opds_registration": "string (optional)",
  "municipal_license": "string (optional)",
  "sisa_code": "string (optional)",
  "caa_number": "string (optional)",
  "caa_issued_at": "date (optional)",
  "caa_expires_at": "date (optional)",
  "notes": "string (optional)"
}
```
**Response 201:**
```json
{
  "data": {
    "uuid": "string",
    "business_name": "string",
    "cuit": "string",
    "category": "string",
    "size": "string",
    "sector": "string",
    "status": "prospect",
    "caa_number": "string | null",
    "caa_issued_at": "date | null",
    "caa_expires_at": "date | null",
    "created_at": "datetime"
  },
  "message": "Generador creado en estado prospect."
}
```
> Crea siempre con `status = prospect` (REGLA-035). `operator_id` seteado automáticamente
> desde el operador activo (CA-G-06).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.create` |
| 409 | CUIT ya existe en el sistema (cualquier operador) — `code: "cuit_exists"` (H-ADMIN-05) |
| 422 | CUIT con dígito verificador inválido — `code: "invalid_cuit"` (REGLA-034) |
| 422 | Otros campos inválidos |

---

### GET /generators/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.view]`
**Request:** sin body
**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "business_name": "string",
    "cuit": "string",
    "category": "string",
    "size": "string",
    "sector": "string",
    "opds_registration": "string | null",
    "municipal_license": "string | null",
    "sisa_code": "string | null",
    "caa_number": "string | null",
    "caa_issued_at": "date | null",
    "caa_expires_at": "date | null",
    "caa_expired": "boolean",
    "status": "string",
    "status_changed_at": "datetime | null",
    "status_reason": "string | null",
    "notes": "string | null",
    "sucursales_count": "integer",
    "responsibles_active_count": "integer",
    "created_at": "datetime",
    "updated_at": "datetime"
  }
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.view` |
| 404 | No existe en el operador activo |

---

### PATCH /generators/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.update]`
**Request:** (todos opcionales — solo campos enviados se actualizan)
```json
{
  "business_name": "string (optional)",
  "category": "string (optional)",
  "size": "string (optional)",
  "sector": "string (optional)",
  "opds_registration": "string (optional)",
  "municipal_license": "string (optional)",
  "sisa_code": "string (optional)",
  "caa_number": "string (optional)",
  "caa_issued_at": "date (optional)",
  "caa_expires_at": "date (optional)",
  "notes": "string (optional)"
}
```
> `cuit` no es editable después del alta.

**Response 200:**
```json
{
  "data": { "...campos actualizados..." },
  "message": "Generador actualizado."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.update` |
| 404 | No existe en el operador activo |
| 422 | Datos inválidos |

---

### DELETE /generators/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.delete]`
**Request:** sin body
**Response 200:**
```json
{
  "message": "Generador dado de baja."
}
```
> Soft delete (REGLA-031). Validación: no tener Pickups recientes activos (REGLA-032;
> verificación completa en SANA-4 — en SANA-1 se rechaza si el modelo tiene relaciones activas
> conocidas).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.delete` |
| 404 | No existe en el operador activo |
| 422 | Tiene relaciones activas que impiden la baja — `code: "has_active_relations"` |

---

### POST /generators/{uuid}/activate

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.activate]`
**Request:** sin body (o body con `status_reason` opcional)
```json
{
  "status_reason": "string (optional)"
}
```
**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "status": "active",
    "status_changed_at": "datetime"
  },
  "message": "Generador activado."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.activate` |
| 404 | No existe en el operador activo |
| 422 | Sin `generator_responsibles.active` — `code: "no_active_responsible"` (REGLA-035) |
| 422 | CAA del Generator vencido o ausente — `code: "caa_expired_or_missing"` (REGLA-035) |
| 422 | Estado no es `prospect` — `code: "invalid_status_transition"` |

---

## Sucursales

### GET /generators/{uuid}/sucursales

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.view]`
**Request:** sin body. Query param `active=true|false` opcional.
**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "alias": "string",
      "address_street": "string",
      "address_number": "string",
      "address_city": "string",
      "address_province": "string",
      "latitude": "decimal(10,7)",
      "longitude": "decimal(10,7)",
      "jurisdiction": "string",
      "active": "boolean",
      "responsibles_count": "integer"
    }
  ]
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.view` |
| 404 | Generator no existe en el operador activo |

---

### POST /generators/{uuid}/sucursales

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.update]`
**Request:**
```json
{
  "alias": "string (required)",
  "address_street": "string (required)",
  "address_number": "string (required)",
  "address_apartment": "string (optional)",
  "address_city": "string (required)",
  "address_province": "string (required)",
  "address_postal_code": "string (required)",
  "latitude": "decimal(10,7) (required — REGLA-040)",
  "longitude": "decimal(10,7) (required — REGLA-040)",
  "phone": "string (optional)",
  "contact_email": "string (optional, email)",
  "business_hours": "object (optional — {lun:'8-17', ...})",
  "pickup_window": "string (optional — '8-12')",
  "special_instructions": "string (optional)",
  "jurisdiction": "string (required — nacional | baires_provincia | caba | larioja | otro)"
}
```
**Response 201:**
```json
{
  "data": {
    "uuid": "string",
    "alias": "string",
    "address_street": "string",
    "address_city": "string",
    "active": true,
    "created_at": "datetime"
  },
  "message": "Sucursal creada."
}
```
> `operator_id` seteado automáticamente desde `generator.operator_id` (CA-G-06, data-model §4).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.update` |
| 404 | Generator no existe en el operador activo |
| 422 | Datos inválidos (coordenadas, jurisdiction) |

---

### GET /sucursales/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.view]`
**Request:** sin body
**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "generator_uuid": "string",
    "alias": "string",
    "address_street": "string",
    "address_number": "string",
    "address_apartment": "string | null",
    "address_city": "string",
    "address_province": "string",
    "address_postal_code": "string",
    "latitude": "decimal(10,7)",
    "longitude": "decimal(10,7)",
    "phone": "string | null",
    "contact_email": "string | null",
    "business_hours": "object | null",
    "pickup_window": "string | null",
    "special_instructions": "string | null",
    "jurisdiction": "string",
    "active": "boolean",
    "created_at": "datetime",
    "updated_at": "datetime"
  }
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.view` |
| 404 | No existe en el operador activo |

---

### PATCH /sucursales/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.update]`
**Request:** mismos campos que POST (todos opcionales).
**Response 200:**
```json
{
  "data": { "...campos actualizados..." },
  "message": "Sucursal actualizada."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.update` |
| 404 | No existe en el operador activo |
| 422 | Datos inválidos |

---

### DELETE /sucursales/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.delete]`
**Request:** sin body
**Response 200:**
```json
{
  "message": "Sucursal dada de baja."
}
```
> Soft delete (REGLA-031).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.delete` |
| 404 | No existe en el operador activo |
| 422 | Tiene responsables activos o relaciones activas — `code: "has_active_relations"` |

---

## Responsables

### GET /sucursales/{uuid}/responsibles

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.view]`
**Request:** sin body. Query param `active=true|false` opcional.
**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "name": "string",
      "dni": "string",
      "role": "string | null",
      "phone": "string | null",
      "email": "string | null",
      "active": "boolean"
    }
  ]
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.view` |
| 404 | Sucursal no existe en el operador activo |

---

### POST /sucursales/{uuid}/responsibles

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.update]`
**Request:**
```json
{
  "name": "string (required)",
  "dni": "string (required)",
  "role": "string (optional — 'Jefe de Residuos', etc.)",
  "phone": "string (optional)",
  "email": "string (optional, email)"
}
```
**Response 201:**
```json
{
  "data": {
    "uuid": "string",
    "name": "string",
    "dni": "string",
    "active": true,
    "created_at": "datetime"
  },
  "message": "Responsable agregado."
}
```
> `operator_id` seteado automáticamente desde `sucursal.operator_id` (CA-G-06).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.update` |
| 404 | Sucursal no existe en el operador activo |
| 422 | Datos inválidos |

---

### GET /responsibles/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.view]`
**Request:** sin body
**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "sucursal_uuid": "string",
    "name": "string",
    "dni": "string",
    "role": "string | null",
    "phone": "string | null",
    "email": "string | null",
    "active": "boolean",
    "created_at": "datetime",
    "updated_at": "datetime"
  }
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.view` |
| 404 | No existe en el operador activo |

---

### PATCH /responsibles/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.update]`
**Request:** (todos opcionales)
```json
{
  "name": "string (optional)",
  "dni": "string (optional)",
  "role": "string (optional)",
  "phone": "string (optional)",
  "email": "string (optional)",
  "active": "boolean (optional)"
}
```
> `active: false` desactiva el responsable sin borrar (REGLA-031 / H-ADMIN-07).
> No invalida troqueles ya firmados (data-model §4).

**Response 200:**
```json
{
  "data": { "...campos actualizados..." },
  "message": "Responsable actualizado."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.update` |
| 404 | No existe en el operador activo |
| 422 | Datos inválidos |

---

### DELETE /responsibles/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:generator.delete]`
**Request:** sin body
**Response 200:**
```json
{
  "message": "Responsable eliminado."
}
```
> Soft delete no aplicado en `generator_responsibles` (sin `deleted_at` en el modelo — ver data-model).
> La baja lógica es vía `active = false`. DELETE físico permitido solo si no tiene troqueles firmados
> (validación completa en SANA-4). En SANA-1 se verifica ausencia de relaciones activas conocidas.

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `generator.delete` |
| 404 | No existe en el operador activo |
| 422 | Tiene relaciones activas que impiden la eliminación — `code: "has_active_relations"` |
