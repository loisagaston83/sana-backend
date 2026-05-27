# Contracts — Users (gestión de usuarios del operador)

Bounded context: CRUD de usuarios dentro del operador activo.
Todos los endpoints requieren `resolve.operator` — el `operator_id` se infiere del middleware,
nunca viaja en el body.

---

### GET /users

**Middleware:** `[sanctum:sanctum, resolve.operator, can:user.view]`
**Request:** sin body. Query params opcionales:

| Param | Tipo | Descripción |
|---|---|---|
| `status` | string | Filtro: `active`, `suspended`, `pending_activation` |
| `role` | string | Filtro por nombre de rol: `Administrativo`, `Recolector`, etc. |
| `search` | string | Búsqueda por nombre o email (LIKE) |
| `per_page` | int | Default 20, máx 100 |
| `page` | int | Default 1 |

**Response 200:**
```json
{
  "data": [
    {
      "uuid": "string",
      "name": "string",
      "email": "string",
      "status": "active | suspended | pending_activation",
      "role": "string",
      "joined_at": "datetime",
      "last_login_at": "datetime | null"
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
> Solo devuelve usuarios con `operator_user.status = active` para el operador activo.
> `role` = rol del usuario **en este operador** (via Spatie `team_id = operator_id`).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `user.view` |

---

### POST /users

**Middleware:** `[sanctum:sanctum, resolve.operator, can:user.create]`
**Request:**
```json
{
  "name": "string (required)",
  "email": "string (required, email, unique a nivel sistema)",
  "role": "string (required — uno de los 5 roles del sistema)"
}
```
**Response 201:**
```json
{
  "data": {
    "uuid": "string",
    "name": "string",
    "email": "string",
    "status": "pending_activation",
    "role": "string",
    "joined_at": "datetime"
  },
  "message": "Usuario creado. Se envió un email de activación."
}
```
> Crea el usuario con `status = pending_activation`, `password = null`. Genera token de activación
> (48h) y encola envío del email. Vincula al operador activo en `operator_user` con `status = active`.
> Asigna el rol en el `team_id` del operador activo (Spatie).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `user.create` |
| 409 | Email ya existe en el sistema — `code: "email_exists"`, incluye `existing_user_uuid` para flujo de vinculación (REGLA-027) |
| 422 | Validación (campo faltante, email inválido, rol no válido) |

> REGLA-025: el Admin solo puede crear usuarios en su propio operador activo (garantizado por
> `resolve.operator`). REGLA-026: validar que el rol solicitado sea asignable por este Admin.

---

### GET /users/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:user.view]`
**Request:** sin body
**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "name": "string",
    "email": "string",
    "status": "active | suspended | pending_activation",
    "role": "string",
    "joined_at": "datetime",
    "last_login_at": "datetime | null",
    "activated_at": "datetime | null",
    "created_at": "datetime"
  }
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `user.view` |
| 404 | Usuario no existe en el operador activo (aislamiento multi-tenant, CA-G-01) |

---

### PATCH /users/{uuid}

**Middleware:** `[sanctum:sanctum, resolve.operator, can:user.update]`
**Request:**
```json
{
  "name": "string (optional)",
  "role": "string (optional — uno de los 5 roles)"
}
```
> `email` no es editable (REGLA-024). Solo campos enviados se actualizan.

**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "name": "string",
    "email": "string",
    "status": "string",
    "role": "string"
  },
  "message": "Usuario actualizado."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `user.update` |
| 404 | Usuario no existe en el operador activo |
| 422 | Rol no válido |

---

### POST /users/{uuid}/suspend

**Middleware:** `[sanctum:sanctum, resolve.operator, can:user.suspend]`
**Request:** sin body (o body vacío)
**Response 200:**
```json
{
  "message": "Usuario suspendido.",
  "data": {
    "uuid": "string",
    "status": "suspended"
  }
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `user.suspend` |
| 404 | Usuario no existe en el operador activo |
| 422 | Usuario ya está suspendido — `code: "already_suspended"` |

> Invalida sesiones activas del usuario en el primer request subsiguiente (CA-G-05).
> Audita `updated` del modelo `User` (REGLA-029).

---

### POST /users/{uuid}/reactivate

**Middleware:** `[sanctum:sanctum, resolve.operator, can:user.suspend]`
**Request:** sin body
**Response 200:**
```json
{
  "message": "Usuario reactivado.",
  "data": {
    "uuid": "string",
    "status": "active"
  }
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `user.suspend` |
| 404 | Usuario no existe en el operador activo |
| 422 | Usuario no está suspendido — `code: "not_suspended"` |

---

### POST /users/{uuid}/resend-activation

**Middleware:** `[sanctum:sanctum, resolve.operator, can:user.create]`
**Request:** sin body
**Response 200:**
```json
{
  "message": "Link de activación reenviado."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin auth |
| 403 | Sin permiso `user.create` |
| 404 | Usuario no existe en el operador activo |
| 422 | Usuario ya activado — `code: "already_activated"` |

> Invalida token anterior y genera uno nuevo de 48h (REGLA-008).
