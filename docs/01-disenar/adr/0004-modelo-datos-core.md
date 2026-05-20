# ADR-0004: Modelo de datos core — Pickup como agregado central

- **Estado:** Aceptada
- **Fecha:** 2026-05-19
- **Decisores:** Tech Lead

## Contexto

El flujo del residuo en SANA es: Generator → (Pickup) → Plant → Disposición Final. El manifiesto regulatorio se construye a partir de los eventos de Pickup + Reception. Necesitamos definir la entidad raíz del agregado operativo.

Emergido del discovery completo (Rondas 1-4). Ver `docs/01-disenar/data-model.md` para el schema completo.

Supuesto S6 (confirmado): modelo central = Generador → Pickup → Recepción → Tratamiento → Disposición.

## Opciones consideradas

**A. Pickup como agregado raíz.** El evento de recolección (Pickup) es la entidad central. Tiene PickupItems (detalle por tipo), PickupAttachments (fotos), PickupTag (QR), PickupCorrection. El Manifiesto se genera a partir del Pickup.

**B. Manifiesto como raíz.** El documento regulatorio es la entidad central. Los eventos operativos son subordinados.

## Decisión

**Opción A.** El `Pickup` es el evento primario, el documento (troquel PDF) es el output. Esto refleja mejor la operativa real: primero ocurre la recolección, después se genera la documentación.

## Consecuencias

- UUID generado en cliente para Pickup (entidad offline). Ver ADR-0007.
- Inmutabilidad: Pickup completado no se modifica. Correcciones via `PickupCorrection` con aprobación de Admin.
- Código del troquel: `TRQ-{YYMMDD}-{NNNN}`, correlativo por Operador por día, asignado al sincronizar (no al capturar offline).
- Etapas 4 (Tratamiento) y 5 (Disposición Final) son placeholders en MVP. Ver P43-P48 en `preguntas-abiertas.md`.
- El schema completo de todas las entidades está en `docs/01-disenar/data-model.md`.

## Referencias

- `docs/01-disenar/data-model.md` — schema completo.
- Supuesto S6 (confirmado), S22, S23.
- Preguntas P43-P48 (Etapas 4 y 5 pendientes).
