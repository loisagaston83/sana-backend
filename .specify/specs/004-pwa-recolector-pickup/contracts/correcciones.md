# Contract — F4: corrección post-firma (Admin)

La recolección firmada es **inmutable**: los errores (peso, bolsas) se corrigen con una corrección que
**debe aprobar un Administrativo distinto** del que la registró (segregación de funciones). El original
no cambia; la corrección genera un PDF hijo encadenado.

> **Permisos pendientes**: el Recolector NO hace esto. Hay que definir `pickup_correction.create` y
> `pickup_correction.approve` (Administrativo) en `Permissions.php` + `RoleSeeder` — no existen aún.

---

## POST /api/v1/pickups/{uuid}/corrections

Registra una corrección (estado `pending`).

**Middleware:** `[sanctum, resolve.operator, can:pickup_correction.create]`
**Request:**
```json
{
  "field_corrected": "bag_count | declared_weight_kg",
  "old_value": "string", "new_value": "string",
  "reason": "string (required)"
}
```
**Response 201:** `{ "data": { "uuid", "status": "pending", "field_corrected", "old_value", "new_value" } }`
> `requested_by_user_id` = usuario autenticado.

**Errores:** 401 · 403 · 404 pickup inexistente en el operador · 422 datos inválidos.

---

## POST /api/v1/pickup-corrections/{uuid}/approve

Aprueba (o rechaza) una corrección. **Debe** ser un Administrativo distinto del solicitante.

**Middleware:** `[sanctum, resolve.operator, can:pickup_correction.approve]`
**Request:** `{ "decision": "approved | rejected" }`
**Response 200:** `{ "data": { "uuid", "status": "approved", "approved_at", "pdf_url" } }`
**Side effects (si approved):** genera el PDF hijo encadenado al troquel original (job).

**Errores:**

| Código | Condición |
|---|---|
| 401 / 403 | sin auth / sin `pickup_correction.approve` |
| 409 | `approved_by` == `requested_by` — `code: "correction.same_user"` (segregación de funciones) |
| 409 | la corrección no está `pending` — `code: "correction.invalid_state"` |
