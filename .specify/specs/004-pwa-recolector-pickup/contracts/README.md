# Contracts — SANA-4 PWA del Recolector

Contratos REST del dominio **Trazabilidad**. Todos requieren `auth:sanctum` + `resolve.operator`
(operador activo fijo durante el turno). Las entidades offline viajan con **`uuid` generado en el
cliente** y los endpoints de sync son **idempotentes** (mismo `uuid` → 200 con el registro existente,
sin duplicar — ADR-0007).

| Archivo | Qué cubre | Permiso |
|---|---|---|
| [`chofer-ruta.md`](./chofer-ruta.md) | F1 — descarga de la ruta del día + datos para operar offline | `route.view_own` |
| [`pickups-sync.md`](./pickups-sync.md) | F2/F2b/F3 — alta/sync de pickups, adjuntos, completar, cancelar | `pickup.create`, `pickup.complete` |
| [`correcciones.md`](./correcciones.md) | F4 — corrección post-firma con aprobación (Admin) | **pendiente: definir `pickup_correction.*`** |

**Troquel (F5)**: no es un endpoint del chofer; lo genera un **job** tras el sync (código TRQ con lock
pesimista, hash SHA-256, PDF a S3, email). El `code`/`pdf_url` aparecen en el Pickup cuando el job
termina.

**Gap de permisos**: el rol Recolector tiene `route.view_own`/`pickup.create`/`pickup.complete`. Las
**correcciones** (Admin) necesitan permisos nuevos (p. ej. `pickup_correction.create` /
`pickup_correction.approve`) que **aún no existen** en `Permissions.php` → agregarlos en la
implementación (con su asignación al Administrativo en `RoleSeeder`).
