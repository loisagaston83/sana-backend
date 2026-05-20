# Mapeo Pickup → Lote

> Este es el archivo más importante para la integración entre MVP y V2.

## El problema

El MVP usa el modelo Pickup-céntrico (ADR-0004) donde la unidad operativa es el acto de recolección. La arquitectura de agentes habla de "lote" como unidad de trazabilidad individual. Un `Pickup` puede contener múltiples `PickupItems` de tipos de residuo distintos.

## El mapeo propuesto

| Concepto en V2 (agentes) | Entidad en MVP (Laravel) |
|---|---|
| Lote | `PickupItem` |
| Transacción operativa | `Pickup` |

- Un **Lote** en el contexto de agentes corresponde a un **PickupItem** del modelo de datos del MVP
- El **Pickup** es la transacción operativa que agrupa N Lotes recogidos en una misma visita
- La firma digital cubre el Pickup completo, no cada Lote/PickupItem individual
- El troquel PDF se emite por Pickup pero referencia los PickupItems/Lotes individuales

## Distribución por agente

| Agente | Opera sobre | Razón |
|---|---|---|
| Trazabilidad | `PickupItem` (cada contenedor individual) | Cadena de custodia individual por tipo de residuo |
| Logística | `Pickup` (la visita como unidad logística) | Optimización de rutas por paradas, no por ítem |
| Reportes | Ambos según contexto | Manifiestos por Pickup; reportes regulatorios agregados por PickupItem/tipo |

## Decisión pendiente para V2

¿Se modela una entidad `Lote` separada que apunte al `PickupItem` original, o se trata al `PickupItem` como el lote para todos los efectos?

La respuesta depende de si V2 necesita un ciclo de vida del lote independiente del ciclo de vida del Pickup que lo contiene. Si un `PickupItem` puede seguir en trazabilidad activa después de que el `Pickup` padre está cerrado, se necesita la entidad `Lote` separada.

## Lo que el MVP debe garantizar para que V2 funcione

- Cada `PickupItem` tiene UUID propio — **ya lo tiene en el modelo de datos actual**
- Los Services de Laravel que operan sobre `PickupItems` están en el namespace `App\Services\Trazabilidad`
- Los reportes regulatorios pueden consultarse tanto por `Pickup` como por `PickupItem` (no solo agregado por pickup)
