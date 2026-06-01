# API Contracts — SANA-1 (Auth + multi-tenant + CRUDs base)

> **Regla crítica**: `operator_id` NUNCA viaja en request body. Se infiere siempre del middleware
> `resolve.operator` vía header `X-Operator-Id`. Todo endpoint marcado con `resolve.operator` hereda
> este invariante automáticamente.

## Capas de middleware

| Capa | Alias | Descripción |
|---|---|---|
| Públicos | — | Sin autenticación (solo throttle global) |
| Auth sin operador | `[sanctum:sanctum]` | Usuario autenticado, sin contexto de operador |
| Auth con operador | `[sanctum:sanctum, resolve.operator, can:X]` | Usuario autenticado + operador activo validado + permiso |

## Índice de archivos

| Archivo | Bounded context | Endpoints |
|---|---|---|
| [`auth.md`](./auth.md) | Sesión / identidad | `GET /sanctum/csrf-cookie`, `POST /login`, `POST /logout`, `POST /forgot-password`, `POST /reset-password`, `POST /activate`, `POST /activate/resend` |
| [`account.md`](./account.md) | Cuenta propia | `GET /me`, `GET /me/operators`, `PATCH /me/password` |
| [`users.md`](./users.md) | Gestión de usuarios | `GET /users`, `POST /users`, `GET /users/{uuid}`, `PATCH /users/{uuid}`, `POST /users/{uuid}/suspend`, `POST /users/{uuid}/reactivate`, `POST /users/{uuid}/resend-activation` |
| [`generators.md`](./generators.md) | Generadores, Sucursales, Responsables | `GET/POST /generators`, `GET/PATCH/DELETE /generators/{uuid}`, `POST /generators/{uuid}/activate`, `GET/POST /generators/{uuid}/sucursales`, `GET/PATCH/DELETE /sucursales/{uuid}`, `GET/POST /sucursales/{uuid}/responsibles`, `GET/PATCH/DELETE /responsibles/{uuid}` |
| [`fleet.md`](./fleet.md) | Vehículos y Choferes | `GET/POST /vehicles`, `GET/PATCH/DELETE /vehicles/{uuid}`, `PUT /vehicles/{uuid}/residue-types`, `GET/POST /drivers`, `GET/PATCH/DELETE /drivers/{uuid}` |
| [`plants.md`](./plants.md) | Plantas de tratamiento | `GET/POST /plants`, `GET/PATCH/DELETE /plants/{uuid}`, `PUT /plants/{uuid}/residue-types` |
| [`catalogs.md`](./catalogs.md) | Catálogos compartidos | `GET /residue-types` |

## Prefijo global

Todos los endpoints tienen prefijo `/api/v1`. Los contratos omiten el prefijo por brevedad.

## Formato de error estándar

```json
{
  "code": "string",
  "message": "string"
}
```

Errores de validación (422):
```json
{
  "message": "string",
  "errors": {
    "campo": ["mensaje de error"]
  }
}
```

Errores de negocio con detalle estructurado:

Un error no-422 puede adjuntar datos en `errors`, conservando `code` y `message` en root.

```json
{
  "code": "string",
  "message": "string",
  "errors": {
    "clave": "valor"
  }
}
```

Ejemplo — 401 cuenta bloqueada (REGLA-004): `errors.locked_until` con timestamp ISO 8601
(con offset).
