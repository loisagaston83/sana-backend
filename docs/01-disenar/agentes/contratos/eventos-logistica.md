# Contratos — Agente de Logística

> Diseño anticipado para V2. No implementar en el MVP.

## Eventos

| Dir. | Evento | Descripción | Payload clave |
|---|---|---|---|
| ← Recibe | SOLICITUD_RECOL | Nueva solicitud de recolección (manual o predictiva) | generador_id, volumen_estimado, ventana_horaria, prioridad |
| ← Recibe | RUTA_REOPTIMIZAR | Cambio que invalida una ruta activa | ruta_id, motivo, nuevas_prioridades[], timestamp |
| → Emite | RECOLECCION_COMPLETADA | Chofer cerró la recolección en campo | ruta_id, lote_ids[], chofer_id, timestamp_fin, foto_evidencia_url |
| → Emite | ETA_UPDATED | Actualización de hora estimada de llegada | parada_id, eta_nuevo, chofer_id, motivo_desvio |

## Notas

- SOLICITUD_RECOL puede generarse manualmente desde el portal del Generador o por trigger predictivo del propio agente (basado en demanda histórica con Prophet).
- RECOLECCION_COMPLETADA es uno de los dos eventos que el orquestador espera para avanzar el estado a "Recolectado". El otro es LOTE_TRANSFERIDO del Agente de Trazabilidad (handoff doble — ver `state-machine-residuo.md`).
- ETA_UPDATED se emite al portal del Generador para visibilidad en tiempo real.
- Todos los eventos emitidos incluyen el envelope estándar con `operator_id` y `correlation_id`. Ver `contratos/README.md`.
