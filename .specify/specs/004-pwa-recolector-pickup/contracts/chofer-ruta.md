# Contract — F1: ruta del día del Recolector

## GET /api/v1/me/route-today

Descarga la **ruta publicada del día** asignada al Recolector autenticado + los datos maestros que la
PWA necesita para operar offline. Es el payload de inicio de turno (≈<300KB, S16).

**Middleware:** `[sanctum, resolve.operator, can:route.view_own]`
**Request:** sin body. Query opcional `date` (default hoy).
**Response 200:**
```json
{
  "data": {
    "route": {
      "uuid": "string",
      "scheduled_at": "date",
      "status": "published | in_progress",
      "plant": { "uuid": "string", "name": "string" },
      "vehicle": { "uuid": "string", "plate": "string" },
      "stops": [
        {
          "uuid": "string",
          "sequence_order": "integer",
          "sucursal": {
            "uuid": "string", "alias": "string",
            "address": "string", "latitude": "decimal", "longitude": "decimal",
            "pickup_window": "string | null",
            "expected_residue_types": [ { "uuid": "string", "code": "A|B|C", "name": "string" } ],
            "responsibles": [ { "uuid": "string", "name": "string" } ]
          }
        }
      ]
    },
    "pickup_tags": [ { "code": "string", "status": "assigned" } ],
    "residue_types": [ { "uuid": "string", "code": "string", "name": "string" } ]
  }
}
```
> `expected_residue_types` salen de `sucursal_residue_type` (P60). Sólo se devuelve la ruta del chofer
> autenticado (su `driver_id`), en estado publicada/en curso.

**Errores:**

| Código | Condición |
|---|---|
| 401 / 403 | sin auth / sin `route.view_own` |
| 404 | sin ruta asignada para la fecha — `code: "route.none_today"` (la PWA muestra "no tenés rutas hoy") |
