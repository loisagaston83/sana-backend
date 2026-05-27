# Contracts — Account (cuenta propia)

Bounded context: información y operaciones del usuario autenticado sobre su propia cuenta.
No requieren contexto de operador — el `operator_id` nunca aplica acá.

---

### GET /me

**Middleware:** `[sanctum:sanctum]`
**Request:** sin body
**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "name": "string",
    "email": "string",
    "status": "active | suspended | pending_activation",
    "activated_at": "datetime | null",
    "last_login_at": "datetime | null",
    "created_at": "datetime"
  }
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin sesión activa |

---

### GET /me/operators

**Middleware:** `[sanctum:sanctum]`
**Request:** sin body
**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "business_name": "string",
      "cuit": "string",
      "caa_expires_at": "date | null",
      "caa_expired": "boolean",
      "joined_at": "datetime",
      "status": "active"
    }
  ]
}
```
> Solo devuelve operadores con `operator_user.status = active`. Orden: `business_name` ASC.
> `caa_expired` es calculado (`caa_expires_at < today`). Sirve para la pantalla de selección de
> operador post-login (H-USER-01) y para el cambio en caliente (H-USER-02).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin sesión activa |

---

### PATCH /me/password

**Middleware:** `[sanctum:sanctum]`
**Request:**
```json
{
  "current_password": "string (required)",
  "password": "string (required, min:8)",
  "password_confirmation": "string (required)"
}
```
**Response 200:**
```json
{
  "message": "Contraseña actualizada correctamente."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin sesión activa |
| 422 | `current_password` incorrecto — `code: "wrong_current_password"` |
| 422 | Nueva password igual a la actual — `code: "same_password"` (REGLA-012) |
| 422 | Password no cumple mínimo 8 caracteres (REGLA-003) |
| 422 | `password_confirmation` no coincide |

> Al cambiar exitosamente: invalida **todas las demás** sesiones activas del usuario, excepto la
> actual (REGLA-009). Audita evento `password_changed` (REGLA-028).
