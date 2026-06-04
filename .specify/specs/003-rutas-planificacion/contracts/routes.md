# Contracts — Routes (rutas concretas)

Bounded context: planificación y publicación de la ruta del día. Máquina de estados ADR-0023.
Todos los endpoints: `auth:sanctum` + `resolve.operator` + `can:...`.

---

## GET /routes

**Middleware:** `[sanctum, resolve.operator, can:route.view]`
**Request:** sin body. Query params opcionales:

| Param | Tipo | Descripción |
|---|---|---|
| `status` | string | `draft`, `published`, `in_progress`, `completed`, `closed` |
| `scheduled_from` / `scheduled_to` | date | rango de `scheduled_at` |
| `driver_uuid` | uuid | filtra por chofer asignado |
| `per_page` / `page` | int | default 20 / máx 100 |

**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "scheduled_at": "date",
      "status": "draft | published | in_progress | completed | closed",
      "plant": { "uuid": "string", "name": "string" },
      "driver": { "uuid": "string", "name": "string" } ,
      "vehicle": { "uuid": "string", "plate": "string" },
      "stops_count": "integer",
      "from_template": "boolean",
      "published_at": "datetime | null"
    }
  ],
  "meta": { "current_page": "integer", "per_page": "integer", "total": "integer", "last_page": "integer" }
}
```
**Errores:** 401 sin auth · 403 sin `route.view`.

---

## POST /routes

Crea una ruta ad-hoc en estado `draft`.
**Middleware:** `[sanctum, resolve.operator, can:route.create]`
**Request:**
```json
{
  "plant_uuid": "uuid (required — planta del operador)",
  "scheduled_at": "date (required)",
  "driver_uuid": "uuid (optional — chofer del operador)",
  "vehicle_uuid": "uuid (optional — vehículo del operador)",
  "notes": "string (optional)",
  "stops": [
    { "sucursal_uuid": "uuid (required)", "sequence_order": "integer (required)", "estimated_duration_min": "integer (optional)" }
  ]
}
```
**Response 201:** `RouteDetailResource` con `status: "draft"`, `message: "Ruta creada."`
> `operator_id` automático. `status` no se acepta en el body (ADR-0023).

**Errores:** 401 · 403 sin `route.create` · 422 `plant_uuid`/`driver_uuid`/`vehicle_uuid`/`sucursal_uuid`
de otro operador o inexistentes (cross-tenant) · 422 datos inválidos.

---

## GET /routes/{uuid}

**Middleware:** `[sanctum, resolve.operator, can:route.view]`
**Response 200:** `RouteDetailResource`:
```json
{
  "data": {
    "uuid": "string",
    "scheduled_at": "date",
    "status": "string",
    "plant": { "uuid": "string", "name": "string" },
    "driver": { "uuid": "string", "name": "string" } ,
    "vehicle": { "uuid": "string", "plate": "string" },
    "from_template": "boolean",
    "template_uuid": "uuid | null",
    "published_at": "datetime | null",
    "started_at": "datetime | null",
    "completed_at": "datetime | null",
    "closed_at": "datetime | null",
    "notes": "string | null",
    "stops": [
      {
        "uuid": "string",
        "sequence_order": "integer",
        "estimated_duration_min": "integer | null",
        "sucursal": { "uuid": "string", "alias": "string", "address": "string", "latitude": "decimal", "longitude": "decimal", "pickup_window": "string | null" }
      }
    ],
    "created_at": "datetime",
    "updated_at": "datetime"
  }
}
```
**Errores:** 401 · 403 · 404 no existe en el operador activo.

---

## PATCH /routes/{uuid}

Edita una ruta **solo mientras está en `draft`** (asignar chofer/vehículo, cambiar planta/fecha/notas).
**Middleware:** `[sanctum, resolve.operator, can:route.update]`
**Request:** campos opcionales: `plant_uuid`, `scheduled_at`, `driver_uuid`, `vehicle_uuid`, `notes`.
**Response 200:** `RouteDetailResource`, `message: "Ruta actualizada."`

**Errores:** 401 · 403 sin `route.update` · 404 · 422 cross-tenant · 422 `route.locked` si `status != draft`.

---

## DELETE /routes/{uuid}

Baja lógica de una ruta en `draft`.
**Middleware:** `[sanctum, resolve.operator, can:route.delete]`
**Response 200:** `message: "Ruta eliminada."`
**Errores:** 401 · 403 · 404 · 422 `route.locked` si `status != draft`.

---

## Paradas — /routes/{uuid}/stops

Gestión de `route_stops` mientras la ruta está en `draft`. Permiso `can:route.update`.

### PUT /routes/{uuid}/stops
Reemplaza el set completo de paradas (sync).
**Request:**
```json
{
  "stops": [
    { "sucursal_uuid": "uuid (required)", "sequence_order": "integer (required)", "estimated_duration_min": "integer (optional)" }
  ]
}
```
**Response 200:** `RouteDetailResource` (con `stops` actualizado), `message: "Paradas actualizadas."`
**Errores:** 401 · 403 · 404 · 422 sucursal de otro operador · 422 `sequence_order` duplicado ·
422 `route.locked` si `status != draft`.

---

## Transiciones de estado (ADR-0023)

Endpoints de acción; `status` no se modifica por PATCH. Progresión única
`draft → published → in_progress → completed → closed`. `start`/`complete` → SANA-4.

### POST /routes/{uuid}/publish
**Middleware:** `[sanctum, resolve.operator, can:route.publish]`
**Request:** sin body.
**Response 200:** `RouteDetailResource` con `status: "published"`, `published_at` seteado,
`message: "Ruta publicada."`
**Guarda (todas deben cumplirse):** ≥1 parada · chofer y vehículo asignados · CAA vigente del operador
y de los generadores de las paradas · compatibilidad de tipos de residuo con vehículo y planta.

**Errores:**

| Código | Condición |
|---|---|
| 401 / 403 | sin auth / sin `route.publish` |
| 404 | no existe en el operador activo |
| 409 | la ruta no está en `draft` — `code: "route.invalid_state"` |
| 422 | sin paradas — `code: "route.no_stops"` |
| 422 | falta chofer o vehículo — `code: "route.missing_assignment"` |
| 422 | CAA vencido (operador o generador) — `code: "route.caa_expired"` |
| 422 | tipo de residuo incompatible con vehículo/planta — `code: "route.incompatible_residue"` |

### POST /routes/{uuid}/close
**Middleware:** `[sanctum, resolve.operator, can:route.close]`
**Response 200:** `status: "closed"`, `closed_at` seteado, `message: "Ruta cerrada."`
**Errores:** 401 · 403 · 404 · 409 `route.invalid_state` si no está en `completed`.

---

> **Nota de auditoría (ADR-0015):** toda transición de estado queda registrada en `audits`.
> **Nota de bloqueo automático (ADR-0024):** `routes:publish-due` aplica la misma guarda que
> `POST /publish`; si falla, la ruta permanece en `draft` señalada para revisión (no se fuerza).
