# ADR-0007: UUIDs generados en cliente para entidades offline

- **Estado:** Aceptada
- **Fecha:** 2026-05-19
- **Decisores:** Tech Lead

## Contexto

Las entidades capturables offline (Pickup, PickupItem, PickupAttachment) se crean en el dispositivo del chofer sin conectividad. Al sincronizar, el servidor no puede asignar IDs porque el cliente ya usó esa entidad localmente (puede haberla referenciado en otras entidades locales). Si el servidor asignara el ID, la sync queue necesitaría un sistema de re-mapeo de IDs temporales → IDs reales. Complejo y propenso a errores.

## Opciones consideradas

**A. Cliente genera UUID (char 36), servidor lo respeta como identificador de API.**

**B. Servidor genera ID autoincremental con Idempotency-Key en header.**

## Decisión

**Opción A.** Las tablas de entidades offline tienen dos columnas de ID:
- `id bigint auto_increment` — para uso interno (JOINs, índices). No se expone en la API.
- `uuid char(36) unique` — generado en cliente. Es el ID que viaja por la API.

Laravel `HasUuids` maneja esto nativamente. El servidor acepta el UUID del cliente y no genera uno nuevo.

Si llega un segundo POST con el mismo UUID, el server devuelve 200 con el registro existente (idempotencia natural).

## Consecuencias

- Entidades afectadas en MVP: `Pickup`, `PickupItem`, `PickupAttachment`, `PickupCorrection`.
- Entidades online (no offline): usan `HasUuids` estándar de Laravel (server genera UUID).
- Colisiones de UUID: probabilidad astronómicamente baja (~1 en 10^36). No es un riesgo práctico.
- Los UUIDs son opacos (no contienen fecha ni secuencia). El código del troquel (`TRQ-...`) es el identificador human-friendly.
- El código del troquel se asigna en el servidor al sincronizar, no en el cliente. El cliente muestra "sincronizando..." hasta recibir el código final.

## Referencias

- ADR-0006 — offline-first PWA.
- Supuesto S31 (Claude Code lee el andamio).
- D7 en inventario de decisiones.
