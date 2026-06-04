# Contracts — SANA-3 Planificación de rutas

Contratos REST por bounded context (dominio **Logística**). Todos los endpoints requieren
`auth:sanctum` + `resolve.operator`; el `operator_id` se infiere del middleware (header
`X-Operator-Id`) y **nunca** viaja en el body. Identificador externo siempre `uuid`.

| Archivo | Contexto | Endpoints |
|---|---|---|
| [`routes.md`](./routes.md) | Rutas concretas + paradas + transiciones de estado | `/routes`, `/routes/{uuid}/stops`, `/routes/{uuid}/{publish\|close}` |
| [`route-templates.md`](./route-templates.md) | Plantillas recurrentes + sus paradas | `/route-templates`, `/route-templates/{uuid}/stops` |
| [`pickup-requests.md`](./pickup-requests.md) | Solicitudes bajo demanda | `/pickup-requests`, `/pickup-requests/{uuid}/{assign\|cancel}` |

Convenciones de salida: API Resources (ADR-0022), envoltura `{ data, message }`. Errores con
`{ code, message }` y código HTTP semántico. `start`/`complete` (transiciones de ejecución) se
documentan en SANA-4 (las dispara la PWA del Recolector); acá solo se exponen `publish` y `close`.
