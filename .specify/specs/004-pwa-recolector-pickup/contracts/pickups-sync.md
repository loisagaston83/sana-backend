# Contract — F2/F2b/F3: sync de pickups

Idempotente por `uuid` de cliente (ADR-0007). El mismo `uuid` reenviado → **200** con el registro
existente (no crea otro). Multi-tenant + sólo la ruta del propio chofer.

---

## POST /api/v1/pickups

Crea/sincroniza un pickup **completado** (con sus ítems). Capturado offline, se envía al recuperar señal.

**Middleware:** `[sanctum, resolve.operator, can:pickup.complete]`
**Request:**
```json
{
  "uuid": "uuid (required — generado en el cliente)",
  "route_uuid": "uuid (required)",
  "sucursal_uuid": "uuid (required)",
  "responsible_uuid": "uuid (required para completar — quién firma)",
  "arrived_at": "datetime (required)",
  "arrived_lat": "decimal", "arrived_lng": "decimal",
  "completed_at": "datetime (required)",
  "completed_lat": "decimal", "completed_lng": "decimal",
  "signature_data": "string (required — base64 de la firma)",
  "tag_code": "string (required — QR del talonario)",
  "items": [
    { "uuid": "uuid", "residue_type_uuid": "uuid", "bag_count": "int", "declared_weight_kg": "decimal" }
  ]
}
```
**Response 201** (creado) **/ 200** (ya existía — idempotente): `PickupResource` con `status: "completed"`
y `code: null` hasta que el job de troquel lo asigne (luego aparece `code` y `troquel_pdf_url`).
**Side effects:** despacha `GenerateTroquelJob` (código TRQ con lock pesimista, hash SHA-256, PDF→S3, email).

**Errores:**

| Código | Condición |
|---|---|
| 401 / 403 | sin auth / sin `pickup.complete` |
| 409 | el pickup ya está completado/inmutable y el payload difiere — `code: "pickup.immutable"` |
| 422 | datos inválidos / `tag_code` ya usado — `code: "pickup.tag_used"` (conflicto, marcar para revisión) |
| 422 | CAA vencido (operador/generador) — `code: "pickup.caa_expired"` |

---

## POST /api/v1/pickups/{uuid}/attachments

Sube una foto del retiro (multipart). Idempotente por `uuid` del attachment.

**Middleware:** `[sanctum, resolve.operator, can:pickup.complete]`
**Request (multipart):** `uuid`, `type` (`bags_photo|scale_photo`), `file`.
**Response 201/200:** `{ "data": { "uuid", "type", "file_path", "uploaded_at" } }`

---

## POST /api/v1/pickups/{uuid}/cancel

Cancela una parada (F2b). No emite troquel.

**Middleware:** `[sanctum, resolve.operator, can:pickup.complete]`
**Request:**
```json
{
  "uuid": "uuid (required — del pickup, generado en cliente)",
  "route_uuid": "uuid", "sucursal_uuid": "uuid",
  "cancellation_reason": "no_responsible_present|no_residues_today|sucursal_closed|refused_signature|other",
  "cancellation_notes": "string (optional)",
  "arrived_lat": "decimal", "arrived_lng": "decimal"
}
```
**Response 201/200:** `PickupResource` con `status: "cancelled"`, sin `code`.

**Errores:** 401 · 403 · 422 motivo inválido · 409 `pickup.immutable` si ya estaba completado.
