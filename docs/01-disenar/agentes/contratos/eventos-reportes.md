# Contratos — Agente de Reportes Regulatorios

> Diseño anticipado para V2. No implementar en el MVP.

## Eventos

| Dir. | Evento | Descripción | Payload clave |
|---|---|---|---|
| ← Recibe | MANIFIESTO_TRIGGER | Estado RECOLECTADO confirmado por el orquestador | lote_id, generador_id, operador_id, chofer_id, fecha_recoleccion |
| ← Recibe | COMPLIANCE_CHECK | Trigger periódico o ante disposición final | operador_id, periodo, jurisdiccion, obligaciones[] |
| → Emite | DOC_GENERADO | PDF generado y firmado digitalmente | doc_id, tipo_doc, lote_id, storage_url, hash_sha256 |
| → Emite | ALERTA_VENCIMIENTO | Obligación regulatoria próxima a vencer | operador_id, obligacion, organismo, fecha_limite, dias_restantes |

## Notas

- **Restricción crítica:** el agente NUNCA inventa datos. Si falta información para generar un documento, emite un evento de solicitud al orquestador y suspende la generación. No completa con datos plausibles bajo ninguna circunstancia.
- MANIFIESTO_TRIGGER llega cuando el orquestador confirma el handoff doble de Recolectado (RECOL_COMPLETADA + LOTE_TRANSFERIDO). El agente no actúa sobre triggers parciales.
- DOC_GENERADO incluye `hash_sha256` del PDF para verificación de integridad. El documento se almacena en S3 (mismo storage que el MVP).
- ALERTA_VENCIMIENTO se genera pro-activamente, no solo ante COMPLIANCE_CHECK. El agente monitorea obligaciones con ventana configurable (ej: 30 días antes del vencimiento).
- Todos los eventos emitidos incluyen el envelope estándar con `operator_id` y `correlation_id`. Ver `contratos/README.md`.
