# Flujo Front — SANA-3 Planificación de rutas

Spec de la interfaz (Vue 3 + Pinia + Vue Router, repo `sana-front`) que consume el
backend de SANA-3 ya implementado. Diseño, no código.

## Contexto y actor

- **Actor único: Administrativo** (back-office). La planificación de rutas es trabajo
  de back-office; los permisos `route.*`, `route_template.*` y `pickup_request.*` son
  del rol Administrativo (RoleSeeder). **No es del Recolector**: el Recolector sólo
  *ve su ruta* (`route.view_own`) y eso es la **PWA de SANA-4**, fuera de este flujo.
- Multi-tenant: todas las llamadas viajan con `X-Operator-Id` (ya resuelto por el
  `apiClient` del front a partir del operador activo).
- Autorización en el front: por **permiso** vía `can()` (nunca por nombre de rol,
  FRONT-003), igual que el resto del front.

## Ubicación en el front

- Módulo nuevo: `src/features/logistica/` (paralelo a `features/admin/`), con
  `service/`, `types/`, `views/`. **No** colgar de `features/recolector/`.
- Nav: sección nueva en `AppShell` — **"Planificación"** (o "Logística") — visible si
  `can('route.view')`, con ítems Rutas / Plantillas / Solicitudes (cada uno filtrado
  por su permiso de view).
- Paths bajo `/planificacion` (o `/gestion/...` para mantener el prefijo de back-office).

## Mapa de vistas

| Vista | Path | Permiso (meta) | Endpoints que consume |
|---|---|---|---|
| Rutas — listado | `/planificacion/rutas` | `route.view` | `GET /routes?status=` |
| Ruta — detalle | `/planificacion/rutas/:uuid` | `route.view` | `GET /routes/{uuid}` + acciones |
| Ruta — crear/editar | `/planificacion/rutas/nueva` · `/:uuid/editar` | `route.create` · `route.update` | `POST/PATCH /routes`, `PUT /routes/{uuid}/stops`, pickers |
| Plantillas — listado | `/planificacion/plantillas` | `route_template.view` | `GET /route-templates?active=` |
| Plantilla — detalle | `/planificacion/plantillas/:uuid` | `route_template.view` | `GET /route-templates/{uuid}` |
| Plantilla — crear/editar | `.../nueva` · `.../:uuid/editar` | `route_template.create/update` | `POST/PATCH /route-templates`, `PUT .../stops` |
| Solicitudes — listado | `/planificacion/solicitudes` | `pickup_request.view` | `GET /pickup-requests?status=` |
| Solicitud — crear | `.../nueva` | `pickup_request.create` | `POST /pickup-requests` |

## Casos de uso

### CU1 — Planificar y publicar la ruta del día (US1, prioritario)

1. El Admin abre **Rutas → Nueva**.
2. Elige **planta destino** (picker desde `GET /plants`), **fecha** (`scheduled_at`),
   y opcionalmente **chofer** (`GET /drivers`) y **vehículo** (`GET /vehicles`).
3. Agrega **paradas** con el **selector de paradas** (ver Componentes): elige un
   generador (`GET /generators`), lista sus sucursales (`GET /generators/{uuid}/sucursales`)
   y agrega las que correspondan; define el **orden** (`sequence_order`).
4. Guarda → `POST /routes` (la ruta nace en `draft`).
5. En el **detalle**, cuando la ruta tiene chofer, vehículo y paradas, el Admin
   presiona **Publicar** → `POST /routes/{uuid}/publish`.
   - Si la guarda falla, el back devuelve 422/409 con `code`; la UI muestra el mensaje
     correspondiente (ver Manejo de errores) y la ruta sigue en `draft`.
6. Editar paradas/chofer/vehículo sólo está habilitado mientras `status === draft`;
   publicada, los controles quedan deshabilitados (la UI no debe permitir el PATCH;
   si igual se intenta, el back responde `route.locked`).

### CU2 — Plantillas recurrentes (US2)

1. **Plantillas → Nueva**: nombre, planta destino, **recurrencia semanal** (day-picker
   de días de la semana), y paradas (mismo selector de paradas).
2. Guarda → `POST /route-templates`. Activar/desactivar con `active`.
3. La **materialización a rutas concretas es automática** (comando `routes:materialize`
   del back); **no hay botón "generar ahora"** en el front. Las rutas materializadas
   aparecen en el listado de Rutas en `draft`.

### CU3 — Solicitudes bajo demanda (US4)

1. **Solicitudes → Nueva**: sucursal (`GET /generators/{uuid}/sucursales`), urgencia,
   ventana preferida → `POST /pickup-requests` (`pending`).
2. Desde el listado/detalle: **Asignar a ruta** (`POST /pickup-requests/{uuid}/assign`
   con `route_uuid`, picker desde `GET /routes`) → `assigned`; o **Cancelar**
   (`POST /pickup-requests/{uuid}/cancel`).

## Componentes nuevos a construir

No hay precedente en el front (hoy son tablas/forms simples). SANA-3 necesita:

1. **Selector de paradas** (`StopPicker`): elegir generador → listar sus sucursales →
   agregar/quitar → reordenar (`sequence_order`). Emite la lista de
   `{ sucursal_uuid, sequence_order, estimated_duration_min? }` que consumen el
   `POST /routes` (campo `stops`) y el `PUT /routes/{uuid}/stops`. **Depende del
   endpoint de sucursales** (ver Dependencias).
2. **Day-picker de recurrencia** (`WeekdayPicker`): selección múltiple de días de la
   semana (ISO 1–7) → `recurrence = { freq: "weekly", days_of_week: [...] }`.
3. **Badge de estado + acciones de transición** (`RouteStateActions`): muestra el
   estado y renderiza los botones según estado + permiso:
   - `draft` → **Publicar** (`route.publish`), editar, eliminar.
   - `published` → sólo lectura (editar deshabilitado).
   - `completed` → **Cerrar** (`route.close`).
   - `in_progress` no se opera desde acá (lo dispara la PWA en SANA-4).
4. **Mapeo de códigos de error** (extender `useApiFormErrors`): traducir los `code`
   del back a mensajes de UI.

## Máquina de estados en la UI (ADR-0023)

```
draft ──Publicar──> published ──(PWA SANA-4)──> in_progress ──(PWA)──> completed ──Cerrar──> closed
```
- La UI sólo expone **Publicar** (draft→published) y **Cerrar** (completed→closed).
- Edición de paradas/chofer/vehículo: habilitada **sólo en `draft`**.

## Manejo de errores (códigos del back → UI)

| `code` (HTTP) | Mensaje sugerido en UI |
|---|---|
| `route.no_stops` (422) | "La ruta no tiene paradas." |
| `route.missing_assignment` (422) | "Asigná chofer y vehículo antes de publicar." |
| `route.caa_expired` (422) | "CAA vencido (operador o generador); no se puede publicar." |
| `route.incompatible_residue` (422) | "El vehículo no puede transportar un tipo de residuo de la ruta." |
| `route.locked` (422) | "La ruta ya está publicada; no se puede editar." |
| `route.invalid_state` (409) | "La ruta no admite esta acción en su estado actual." |
| `pickup_request.invalid_state` (409) | "La solicitud no admite esta acción en su estado actual." |

## Dependencias

- **SANA-2 — endpoint de Sucursales** (`GET /generators/{uuid}/sucursales`): ya
  implementado en la rama `feature/SANA-2-sucursales-endpoints`. **Prerequisito** del
  selector de paradas. (El create/update/delete de sucursales es follow-up del back.)
- SANA-1/2 ya provistos: `GET /plants`, `GET /drivers`, `GET /vehicles`,
  `GET /generators`, auth + operador activo + `can()`.
- Permisos `route.*` / `route_template.*` / `pickup_request.*`: el back ya los asigna
  al Administrativo; el front los recibe en `GET /me/context` y los consume con `can()`.

## Fuera de alcance

- **Mapa de paradas**: diferido del MVP. El listado ordenado de paradas funciona sin
  mapa; se puede sumar después como mejora visual (no bloquea la operación).
- **PWA del Recolector** (`route.view_own`, offline, consumo de la ruta en terreno):
  es **SANA-4**.
- **Compatibilidad de residuo por parada**: el back hoy valida vehículo↔planta; la
  dimensión por parada depende de `sucursal_residue_type` (rama SANA-4) y se conecta
  cuando se implemente (S36 / research §I de SANA-3).

## Referencias

- Contratos del back: `.specify/specs/003-rutas-planificacion/contracts/` (routes,
  route-templates, pickup-requests) y `contracts/generators.md` (sucursales).
- Máquina de estados: ADR-0023. Lock window / materialización: ADR-0024.
- Estado actual del front: `sana-front` (features/admin como patrón a replicar).
