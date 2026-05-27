# Contracts — Auth (sesión / identidad)

Bounded context: autenticación, activación de cuenta y recuperación de contraseña.
Todos los endpoints de este archivo son **públicos** (sin middleware de auth), salvo `POST /logout`.

---

### GET /sanctum/csrf-cookie

**Middleware:** ninguno (público)
**Request:** sin body
**Response 200:** cookie `XSRF-TOKEN` seteada; body vacío o `{}`
**Errores:**

| Código | Condición |
|---|---|
| 500 | Error de configuración del servidor |

> Debe llamarse antes de cualquier `POST`/`PUT`/`DELETE`. El cliente lee el cookie y lo envía
> como header `X-XSRF-TOKEN` en los requests subsiguientes.

---

### POST /login

**Middleware:** ninguno (público), throttle `6,1` (6 intentos por minuto por IP)
**Request:**
```json
{
  "email": "string (required)",
  "password": "string (required)"
}
```
**Response 200:**
```json
{
  "data": {
    "uuid": "string",
    "name": "string",
    "email": "string",
    "status": "active | pending_activation | suspended",
    "operators_count": "integer"
  }
}
```
> Cookie de sesión HttpOnly seteada en la respuesta (Sanctum stateful).

**Errores:**

| Código | Condición |
|---|---|
| 401 | Credenciales inválidas — mensaje genérico (REGLA-005) |
| 401 | Cuenta bloqueada por intentos fallidos — incluye `locked_until` en `errors` (REGLA-004) |
| 422 | Campos requeridos faltantes |
| 429 | Rate limit de throttle global excedido |

> Edge cases: cuenta `pending_activation` → 401 con `code: "account_not_activated"` y mensaje
> específico (§6 spec). Cuenta `suspended` → 401 con mensaje genérico (no revela estado, REGLA-005).
> Tras 5 intentos fallidos: bloqueo 15 min, `locked_until` en respuesta, email de aviso encolado.

---

### POST /logout

**Middleware:** `[sanctum:sanctum]`
**Request:** sin body
**Response 200:**
```json
{
  "message": "Sesión cerrada correctamente."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 401 | Sin sesión activa |

> Invalida solo la sesión actual (H-USER-03). Audita evento `logout` (REGLA-028).

---

### POST /forgot-password

**Middleware:** ninguno (público), throttle silencioso `3 por hora por email` (REGLA-011)
**Request:**
```json
{
  "email": "string (required)"
}
```
**Response 200:**
```json
{
  "message": "Si el email existe en el sistema, recibirás un link de recuperación en breve."
}
```
> Mensaje idéntico exista o no el email (REGLA-006). Si el email no existe o se supera el rate
> limit, la respuesta es igualmente 200 (silencioso).

**Errores:**

| Código | Condición |
|---|---|
| 422 | Campo `email` faltante o formato inválido |

---

### POST /reset-password

**Middleware:** ninguno (público)
**Request:**
```json
{
  "token": "string (required)",
  "email": "string (required)",
  "password": "string (required, min:8)",
  "password_confirmation": "string (required)"
}
```
**Response 200:**
```json
{
  "message": "Contraseña restablecida correctamente. Iniciá sesión con tu nueva contraseña."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 422 | Token inválido, expirado o ya usado — `code: "invalid_reset_token"` (REGLA-007) |
| 422 | Password no cumple mínimo 8 caracteres (REGLA-003) |
| 422 | `password_confirmation` no coincide |
| 422 | Nueva password igual a la actual — `code: "same_password"` (REGLA-012) |

> Al completar: invalida **todas** las sesiones del usuario sin excepción (REGLA-010).
> Audita evento `password_reset` (REGLA-028).

---

### POST /activate

**Middleware:** ninguno (público)
**Request:**
```json
{
  "token": "string (required)",
  "password": "string (required, min:8)",
  "password_confirmation": "string (required)"
}
```
**Response 200:**
```json
{
  "message": "Cuenta activada correctamente. Ya podés iniciar sesión."
}
```
**Errores:**

| Código | Condición |
|---|---|
| 422 | Token inválido, expirado o ya usado — `code: "invalid_activation_token"` (REGLA-008) |
| 422 | Password no cumple mínimo 8 caracteres |
| 422 | `password_confirmation` no coincide |

> Al activar: setea `users.password`, `users.status = active`, `users.activated_at = now()`.
> Token marcado como `used_at = now()` (single-use, REGLA-008).

---

### POST /activate/resend

**Middleware:** ninguno (público), throttle `3 por hora por email`
**Request:**
```json
{
  "email": "string (required)"
}
```
**Response 200:**
```json
{
  "message": "Si tu cuenta existe y aún no fue activada, recibirás un nuevo link de activación."
}
```
> Respuesta idéntica exista o no la cuenta / sea cual sea el estado (previene enumeración).
> Invalida token anterior y emite uno nuevo con TTL de 48h (REGLA-008).

**Errores:**

| Código | Condición |
|---|---|
| 422 | Campo `email` faltante o formato inválido |
