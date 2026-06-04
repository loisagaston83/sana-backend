# Contracts — PickupRequests (solicitudes bajo demanda)

Bounded context: solicitudes de recolección puntuales (~30% del volumen, S15). En SANA-3 las registra y
asigna el Administrativo. Todos: `auth:sanctum` + `resolve.operator` + `can:...`.

---

## GET /pickup-requests

**Middleware:** `[sanctum, resolve.operator, can:pickup_request.view]`
**Request:** query opcionales: `status` (`pending`/`assigned`/`cancelled`), `urgency`, `sucursal_uuid`,
`per_page`/`page`.
**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "sucursal": { "uuid": "string", "alias": "string" },
      "urgency": "normal | urgent",
      "preferred_window": "string | null",
      "status": "pending | assigned | cancelled",
      "assigned_route_uuid": "uuid | null",
      "created_at": "datetime"
    }
  ],
  "meta": { "current_page": "integer", "per_page": "integer", "total": "integer", "last_page": "integer" }
}
```
**Errores:** 401 · 403 sin `pickup_request.view`.

---

## POST /pickup-requests

**Middleware:** `[sanctum, resolve.operator, can:pickup_request.create]`
**Request:**
```json
{
  "sucursal_uuid": "uuid (required — sucursal del operador)",
  "urgency": "string (optional — normal | urgent, default normal)",
  "preferred_window": "string (optional — '14-17')",
  "notes": "string (optional)"
}
```
**Response 201:** `PickupRequestResource` con `status: "pending"`, `message: "Solicitud registrada."`
**Errores:** 401 · 403 sin `pickup_request.create` · 422 `sucursal_uuid` de otro operador o inexistente
· 422 datos inválidos.

---

## POST /pickup-requests/{uuid}/assign

Asigna una solicitud `pending` a una ruta del mismo operador.
**Middleware:** `[sanctum, resolve.operator, can:pickup_request.assign]`
**Request:**
```json
{ "route_uuid": "uuid (required — ruta del operador)" }
```
**Response 200:** `PickupRequestResource` con `status: "assigned"`, `assigned_route_uuid` seteado,
`message: "Solicitud asignada."`
**Errores:**

| Código | Condición |
|---|---|
| 401 / 403 | sin auth / sin `pickup_request.assign` |
| 404 | solicitud o ruta no existe en el operador activo |
| 409 | la solicitud no está en `pending` — `code: "pickup_request.invalid_state"` |
| 422 | `route_uuid` de otro operador (cross-tenant) |

---

## POST /pickup-requests/{uuid}/cancel

**Middleware:** `[sanctum, resolve.operator, can:pickup_request.cancel]`
**Request:** sin body (o `notes` opcional).
**Response 200:** `status: "cancelled"`, `message: "Solicitud cancelada."`
**Errores:** 401 · 403 · 404 · 409 `pickup_request.invalid_state` si ya está `cancelled`.

---

> **Fuera de alcance MVP:** autoservicio del Generador desde su portal (P25 diferido); tratamiento de
> urgencias dentro de la ventana de 24h del día más cercano (P26/P28 diferidos).
