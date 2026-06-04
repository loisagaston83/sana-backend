# ADR-0023: Máquina de estados de Route — transiciones por métodos de dominio, no PATCH de status

- **Estado:** Propuesta
- **Fecha:** 2026-06-04
- **Decisores:** Gastón (dev) + IA arquitecto (diseño SANA-3)

## Contexto

SANA-3 introduce la entidad `Route` (hoja de ruta de un día), cuyo ciclo de vida según el
glosario es `draft → published → in_progress → completed → closed`. El código actual del repo
**no tiene precedente** de máquina de estados: todas las entidades existentes (Generator, Plant,
Driver, Vehicle) son CRUD plano con un `active:boolean`. La salida JSON ya sigue ADR-0022 y la
escritura ya se valida en Form Requests.

El riesgo: si `status` se expone como columna editable vía el `update` genérico (PATCH), cualquier
request con permiso de edición podría saltar de `draft` a `closed` o reabrir una ruta cerrada,
salteando las guardas de negocio (CAA vigente — ADR-0013, compatibilidad de residuos — S20).
Necesitamos una decisión sobre **cómo se gobiernan las transiciones**.

## Opciones consideradas

| Opción | Pros | Contras |
|---|---|---|
| **A. `status` editable vía PATCH** (enum en `update`) | Cero código nuevo, sigue el patrón CRUD actual | Permite transiciones inválidas; las guardas de negocio no tienen dónde colgarse; auditar el "por qué" del cambio es imposible |
| **B. Métodos de transición con guardas + endpoints de acción** | `status` no editable; cada transición valida sus precondiciones; alineado con el patrón de acción que ya existe (`generators/{uuid}/activate`, `users/{uuid}/suspend`) | Hay que escribir los métodos y endpoints; más superficie de rutas |
| **C. Paquete `spatie/laravel-model-states`** | State machine robusta y declarativa | Suma dependencia (requiere ADR propio por la regla del repo); over-engineering para 5 estados lineales |

## Decisión

**Opción B.** `Route.status` es una columna **no `fillable`**, gobernada por métodos de dominio
con guardas en el modelo/servicio, expuestos como **endpoints de acción dedicados** (un verbo por
transición), no como un PATCH genérico de `status`.

- `Route` se crea siempre en `draft` (`StoreRouteRequest` no acepta `status`).
- Transiciones permitidas (única dirección, sin reversa en el MVP):

```
draft ──publish──> published ──start──> in_progress ──complete──> completed ──close──> closed
```

- Endpoints de acción, cada uno con su permiso (ver ADR pendiente de permisos `route.*`):

| Transición | Endpoint | Permiso | Disparador |
|---|---|---|---|
| `draft → published` | `POST /routes/{uuid}/publish` | `route.publish` | Admin (manual) **o** job del ADR-0024 |
| `published → in_progress` | `POST /routes/{uuid}/start` | (consumo PWA) | Recolector inicia turno (SANA-4) |
| `in_progress → completed` | `POST /routes/{uuid}/complete` | (consumo PWA) | Última parada cerrada (SANA-4) |
| `completed → closed` | `POST /routes/{uuid}/close` | `route.close` | Admin/back-office |

- La guarda de `publish` valida las precondiciones de negocio: CAA vigente del Operator y del
  Generador de cada parada (ADR-0013, REGLA-042), chofer y vehículo asignados (S34), y
  compatibilidad vehículo↔residuo↔planta (S20). Si una guarda falla, la transición se rechaza con
  422 y la Route queda en `draft`.
- Los métodos `start`/`complete` se definen en SANA-3 pero su **disparo real vive en SANA-4** (la
  PWA del Recolector los invoca al consumir la ruta). En SANA-3 quedan implementados y testeados a
  nivel de dominio, sin endpoint público todavía si así conviene.

## Consecuencias

- **Inmutabilidad por estado:** una vez `published`, no se pueden editar paradas, chofer ni
  vehículo. Esa regla se aplica en los Form Requests / guards mirando `status != draft`, no en cada
  campo. Concentrar el chequeo en un solo lugar deja la puerta abierta para el flujo de desbloqueo
  (P27) sin reescribir validaciones.
- **Auditoría:** owen-it (ADR-0015) ya registra el cambio de `status` en cada transición. No hace
  falta evento custom salvo que se pida granularidad extra (motivo del cierre, etc.) — diferido.
- **Reversa diferida:** `published → draft` (desbloqueo del Admin con permiso especial) depende de
  **P27**, hoy sin responder. No se modela en el MVP; el guard centralizado permite sumarla luego
  sin tocar el resto.
- **Cancelación:** un estado `cancelled` de Route (distinto del `cancelled` del Pickup) no está en
  el glosario. No se agrega hasta que aparezca el caso; se evita inventar estados.
- **Costo incómodo:** más endpoints y más tests (cada transición es un test de feature obligatorio
  por S32), a cambio de que `status` no sea pisable. Trade-off aceptado: la integridad del ciclo de
  vida regulatorio vale el código extra.

## Referencias

- Glosario: definición de `Route` y estados (`docs/00-descubrir/glosario.md`).
- `docs/01-disenar/data-model.md` — tabla `routes` (campos `status`, `published_at`, `started_at`,
  `completed_at`, `closed_at`).
- ADR-0013 (doble régimen de CAA — guarda de `publish`), ADR-0015 (auditoría), ADR-0022 (API
  Resources), ADR-0024 (lock window y materialización — comparte el guard de `publish`).
- Supuestos S20 (transporte mixto), S28 (planta destino fija), S34 (asignación manual de
  chofer/vehículo).
- Pregunta abierta P27 (desbloqueo dentro de la ventana de 24h) — bloquea la reversa, diferida.
