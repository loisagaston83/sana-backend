# Diseño anticipado de agentes IA — V2

Esta carpeta contiene el diseño de la capa de agentes IA para SANA V2. **No es implementación del MVP.**

El MVP de SANA es un monolito modular Laravel 12 + Vue 3 sin agentes en producción. Esta documentación existe para que un equipo futuro pueda implementar V2 sin redesign del core, aprovechando los límites de módulo que el MVP ya respeta.

Referencia de decisión: [ADR-0009](../adr/0009-capa-agentes-ia-v2.md)

---

## Archivos en esta carpeta

| Archivo | Descripción |
|---|---|
| `arquitectura-general.md` | Orquestador + 3 subagentes + cuatro reglas inmutables del sistema |
| `state-machine-residuo.md` | Los 7 estados del ciclo de vida del lote/pickup y sus transiciones |
| `mapeo-pickup-lote.md` | Cómo el modelo Pickup-céntrico del MVP mapea al concepto de Lote del orquestador |
| `zonas-grises.md` | 5 decisiones pendientes de resolver antes de implementar V2 |
| `contratos/README.md` | Estructura base de los eventos y convenciones de naming |
| `contratos/eventos-trazabilidad.md` | Eventos que recibe y emite el Agente de Trazabilidad |
| `contratos/eventos-logistica.md` | Eventos que recibe y emite el Agente de Logística |
| `contratos/eventos-reportes.md` | Eventos que recibe y emite el Agente de Reportes Regulatorios |
| `harness/escenarios-criticos.md` | Escenarios mínimos que el agent harness debe cubrir en V2 |

---

## Qué garantiza el MVP para que V2 funcione

- Services de Laravel organizados en namespaces separables: `App\Services\Trazabilidad`, `App\Services\Logistica`, `App\Services\Reportes`
- Cada `PickupItem` tiene UUID propio (unidad de trazabilidad individual)
- Los reportes regulatorios pueden consultarse tanto por Pickup como por PickupItem
