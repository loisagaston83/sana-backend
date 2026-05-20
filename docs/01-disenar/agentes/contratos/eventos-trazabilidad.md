# Contratos — Agente de Trazabilidad

> Diseño anticipado para V2. No implementar en el MVP.

## Eventos

| Dir. | Evento | Descripción | Payload clave |
|---|---|---|---|
| ← Recibe | LOTE_CLASIFICAR | Orquestador envía cuando se genera un nuevo residuo | lote_id, tipo_declarado, foto_url, origen_id, timestamp |
| ← Recibe | CICLO_REGISTRAR | Orquestador envía cuando el lote entra a tratamiento | lote_id, tipo_tratamiento, parametros_iniciales, equipo_id |
| → Emite | LOTE_ESTADO_CHANGED | Transición de estado validada por el agente | lote_id, estado_anterior, estado_nuevo, evidencia_url, timestamp |
| → Emite | ALERTA_DISCREPANCIA | Peso, tipo o QR no coincide con manifiesto | lote_id, tipo_discrepancia, valor_esperado, valor_real, severidad |

## Notas

- El agente opera offline-first: puede recibir LOTE_CLASIFICAR mientras está sin señal. Los eventos se almacenan localmente y se sincronizan con el orquestador una vez recuperada la conexión.
- ALERTA_DISCREPANCIA bloquea el avance de estado hasta que el orquestador resuelva la discrepancia (intervención humana o política automática configurada).
- Todos los eventos emitidos incluyen el envelope estándar con `operator_id` y `correlation_id`. Ver `contratos/README.md`.
