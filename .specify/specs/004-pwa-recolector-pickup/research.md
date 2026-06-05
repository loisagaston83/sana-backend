# Research — SANA-4 PWA del Recolector (Phase 0)

Las decisiones de SANA-4 ya estaban tomadas en el flujo `sana-4-pwa-recolector.md` (F1–F5) y los ADRs
0006/0007/0025/0026. Este documento las consolida (Decisión / Rationale / Alternativas). Queda **un**
punto sin resolver que requiere un ADR nuevo (§E — librería de PDF).

## §A — PWA offline-first (sólo Recolector)

- **Decisión**: `vite-plugin-pwa` + service worker + IndexedDB (**Dexie**) en `sana-front`, sólo para la
  vista del Recolector; el resto del sistema es online-only (S13).
- **Rationale**: el chofer opera en zonas sin cobertura; debe capturar evidencia sin red y sincronizar
  al volver.
- **Alternativas**: app nativa (rechazada por costo/tiendas, S14); todo offline (sobre-ingeniería).
- **Fuente**: ADR-0006.

## §B — UUID de cliente + sincronización idempotente

- **Decisión**: las entidades offline (Pickup, PickupItem, PickupAttachment, PickupCorrection) llevan
  `id` interno + `uuid` **generado en el cliente**; el server lo **respeta** y los endpoints de sync son
  **idempotentes** (segundo POST con el mismo uuid → 200 con el registro existente, sin duplicar).
- **Rationale**: la cola offline puede reintentar; el uuid del cliente es la clave de deduplicación.
- **Alternativas**: id server-side + dedupe por heurística — frágil offline. Rechazada.
- **Fuente**: ADR-0007, Constitución Art. III.

## §C — Acceso móvil: HTTPS + cookie-based

- **Decisión**: PWA y API sobre **HTTPS** bajo dominio raíz común, manteniendo **Sanctum cookie-based**
  (no token). Dev/device real: HTTPS por túnel o cert local.
- **Rationale**: service worker/install/cookies `Secure` exigen HTTPS; no se reescribe la auth de SANA-1.
- **Fuente**: ADR-0025.

## §D — Layout mobile-first del Recolector

- **Decisión**: layout dedicado para `/recolector` (sin sidebar, táctil, estados offline visibles),
  separado del `AppShell` de back-office, en el mismo front.
- **Fuente**: ADR-0026.

## §E — Troquel digital (PDF) — RESUELTO (ADR-0027)

- **Decidido**: el **código TRQ** (`TRQ-YYMMDD-NNNN`) se asigna **al sincronizar** con **lock pesimista**
  sobre `pickup_code_sequences` (no offline); el troquel es **inmutable**, se sella con **hash SHA-256 +
  timestamp del servidor** (S29, no AFIP/blockchain), el PDF se sube a **S3** y se notifica por email; la
  generación va en un **job** (queue database).
- **Resuelto (ADR-0027)**: la librería de PDF es **`barryvdh/laravel-dompdf`** (PHP puro). Se descartó
  `spatie/laravel-pdf` por requerir Chromium/Node headless en el worker, lo que contradice el MVP de
  infra propia (S33); el troquel es un documento estructurado simple y el pipeline F5 ya estaba escrito
  sobre DomPDF.
- **Fuente**: flujo F5, S29, Constitución Art. I/V, ADR-0027.

## §F — Captura de GPS en taps explícitos

- **Decisión**: la ubicación se captura en **eventos explícitos** del chofer (tap "llegué" / "completar"),
  no en background continuo.
- **Rationale**: iOS limita GPS en background cuando el navegador no está en foco (ADR-0006); además
  Won't-Have prohíbe tracking GPS continuo (Art. VIII).
- **Fuente**: ADR-0006, Constitución Art. VIII.

## §G — Inmutabilidad + correcciones con aprobación (segregación de funciones)

- **Decisión**: un Pickup **completado es inmutable**; los errores se corrigen vía **PickupCorrection**,
  que **debe aprobar un Administrativo distinto** del que la registró; el original no cambia y la
  corrección genera un **PDF hijo encadenado**.
- **Rationale**: integridad/auditoría del comprobante con valor legal.
- **Fuente**: flujo F4, Constitución Art. V.

## §H — Tipos de residuo esperados por parada

- **Decisión**: provienen de la **Sucursal** (`sucursal_residue_type`, decisión P60, pivote ya modelado
  en la rama SANA-4-sucursal-residue-types). La PWA los muestra en cada parada (F1/F2).
- **Fuente**: P60, S36.

## §I — Cola offline, conflictos y alerta 24h

- **Decisión**: cola offline **ilimitada**; **banner de alerta a las ~24h** si hay pendientes sin sync;
  retry/backoff; los **conflictos** (talonario ya usado, responsable inactivo) se marcan para revisión
  **sin frenar** el resto de la cola.
- **Fuente**: flujo §9 (decisiones cerradas), ADR-0006.
