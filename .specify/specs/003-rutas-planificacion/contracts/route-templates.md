# Contracts — RouteTemplates (plantillas recurrentes)

Bounded context: plantillas que materializan rutas. Todos: `auth:sanctum` + `resolve.operator` + `can:...`.
Recurrencia semanal en MVP (S35).

---

## GET /route-templates

**Middleware:** `[sanctum, resolve.operator, can:route_template.view]`
**Request:** query opcionales: `active` (bool), `plant_uuid`, `per_page`/`page`.
**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "name": "string",
      "plant": { "uuid": "string", "name": "string" },
      "recurrence": { "freq": "weekly", "days_of_week": [1,3,5] },
      "active": "boolean",
      "stops_count": "integer"
    }
  ],
  "meta": { "current_page": "integer", "per_page": "integer", "total": "integer", "last_page": "integer" }
}
```
**Errores:** 401 · 403 sin `route_template.view`.

---

## POST /route-templates

**Middleware:** `[sanctum, resolve.operator, can:route_template.create]`
**Request:**
```json
{
  "name": "string (required)",
  "plant_uuid": "uuid (required — planta del operador)",
  "recurrence": { "freq": "weekly (required)", "days_of_week": "array<int 0-6> (required, no vacío)" },
  "active": "boolean (optional, default true)",
  "stops": [
    { "sucursal_uuid": "uuid (required)", "sequence_order": "integer (required)", "estimated_duration_min": "integer (optional)" }
  ]
}
```
**Response 201:** `RouteTemplateDetailResource`, `message: "Plantilla creada."`
> `operator_id` automático. `recurrence.freq` solo admite `weekly` en el MVP.

**Errores:** 401 · 403 sin `route_template.create` · 422 `plant_uuid`/`sucursal_uuid` de otro operador
o inexistentes · 422 `recurrence` inválida (freq ≠ weekly, días vacíos o fuera de 0-6) · 422 datos
inválidos.

---

## GET /route-templates/{uuid}

**Middleware:** `[sanctum, resolve.operator, can:route_template.view]`
**Response 200:** `RouteTemplateDetailResource`:
```json
{
  "data": {
    "uuid": "string",
    "name": "string",
    "plant": { "uuid": "string", "name": "string" },
    "recurrence": { "freq": "weekly", "days_of_week": [1,3,5] },
    "active": "boolean",
    "stops": [
      { "uuid": "string", "sequence_order": "integer", "estimated_duration_min": "integer | null",
        "sucursal": { "uuid": "string", "alias": "string", "address": "string" } }
    ],
    "created_at": "datetime",
    "updated_at": "datetime"
  }
}
```
**Errores:** 401 · 403 · 404 no existe en el operador activo.

---

## PATCH /route-templates/{uuid}

**Middleware:** `[sanctum, resolve.operator, can:route_template.update]`
**Request:** campos opcionales: `name`, `plant_uuid`, `recurrence`, `active`.
**Response 200:** `RouteTemplateDetailResource`, `message: "Plantilla actualizada."`
> Editar la plantilla **no** afecta rutas ya materializadas (FR-014). Desactivar (`active:false`)
> detiene la generación de nuevas rutas (FR-011).

**Errores:** 401 · 403 sin `route_template.update` · 404 · 422 cross-tenant · 422 `recurrence` inválida.

---

## PUT /route-templates/{uuid}/stops

Reemplaza el set completo de paradas de la plantilla (sync).
**Middleware:** `[sanctum, resolve.operator, can:route_template.update]`
**Request:**
```json
{
  "stops": [
    { "sucursal_uuid": "uuid (required)", "sequence_order": "integer (required)", "estimated_duration_min": "integer (optional)" }
  ]
}
```
**Response 200:** `RouteTemplateDetailResource`, `message: "Paradas de la plantilla actualizadas."`
**Errores:** 401 · 403 · 404 · 422 sucursal de otro operador · 422 `sequence_order` duplicado.

---

## DELETE /route-templates/{uuid}

Baja lógica de la plantilla. No borra rutas ya materializadas.
**Middleware:** `[sanctum, resolve.operator, can:route_template.delete]`
**Response 200:** `message: "Plantilla eliminada."`
**Errores:** 401 · 403 sin `route_template.delete` · 404.

---

> **Materialización (ADR-0024):** no hay endpoint de "generar ahora"; las rutas se generan por el
> comando programado `routes:materialize` (idempotente, unique `(template_id, scheduled_at)`).
