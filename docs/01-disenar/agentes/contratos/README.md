# Contratos de eventos — Convenciones

> Diseño anticipado para V2. No implementar en el MVP.

## Estructura base de cada evento

```json
{
  "event_name": "string",
  "version": "v1",
  "lote_id": "UUID",
  "timestamp_utc": "ISO-8601",
  "source_agent_id": "string",
  "correlation_id": "UUID (traza la operación completa)",
  "operator_id": "UUID (aislamiento multi-tenant)",
  "payload": {}
}
```

## Convenciones

- **`operator_id` en el envelope:** todos los eventos lo llevan para garantizar aislamiento multi-tenant en las colas. Ningún agente procesa eventos de un operador que no le corresponde.
- **`correlation_id`:** se genera al inicio de cada operación y se propaga en todos los eventos derivados. Permite reconstruir la traza completa de una operación.
- **Versionado:** los schemas se versionan con `version: "v1"` para permitir evolución sin romper agentes deployados.
- **Comandos vs eventos:** mantener la distinción explícita. Los comandos son instrucciones al agente (ej: `LOTE_CLASIFICAR`). Los eventos son hechos ocurridos (ej: `LOTE_ESTADO_CHANGED`). No mezclar semánticas.

## Archivos de contratos

| Archivo | Agente |
|---|---|
| `eventos-trazabilidad.md` | Agente de Trazabilidad |
| `eventos-logistica.md` | Agente de Logística |
| `eventos-reportes.md` | Agente de Reportes Regulatorios |
