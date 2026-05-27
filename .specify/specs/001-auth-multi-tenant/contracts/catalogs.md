# Contracts — Catalogs (catálogos compartidos)

Bounded context: catálogos de referencia compartidos entre todos los operadores.
No llevan `operator_id` ni `resolve.operator` — son recursos globales del sistema.
Read-only en SANA-1.

---

### GET /residue-types

**Middleware:** `[sanctum:sanctum]`
**Request:** sin body. Query params opcionales:

| Param | Tipo | Descripción |
|---|---|---|
| `active` | boolean | Filtro `active = true/false` (default: sin filtro) |

**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "code": "string",
      "name": "string",
      "description": "string | null",
      "color_code": "string",
      "hazard_class": "string | null",
      "active": "boolean"
    }
  ]
}
```
> Sin paginación — el catálogo es pequeño y estable. Sin `operator_id` (ADR-0003: catálogos
> compartidos no pasan por `resolve.operator`). Poblado por `ResidueTypeSeeder`.

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin sesión activa |
