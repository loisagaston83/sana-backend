# Implementation Plan: SANA-4 — PWA del Recolector (recolección con troquel digital)

**Branch**: `feature/SANA-4-pwa-recolector` | **Date**: 2026-06-04 | **Spec**: [`spec.md`](./spec.md)

**Input**: Feature specification from `.specify/specs/004-pwa-recolector-pickup/spec.md`

**Note**: El Technical Context y el Constitution Check transcriben decisiones **ya fijadas** por la
constitución y los ADRs 0006 (PWA offline-first), 0007 (UUIDs cliente), 0025 (acceso móvil HTTPS) y
0026 (shell mobile-first), más el flujo `docs/01-disenar/flujos/sana-4-pwa-recolector.md` (F1–F5).
Phase 0 (research) consolida esas decisiones. **Atraviesa dos repos**: `sana-back` (entidades Pickup +
sync + troquel) y `sana-front` (PWA offline).

## Summary

SANA-4 es la **ejecución en terreno**: el Recolector ve su ruta del día publicada (SANA-3) en una **PWA
offline-first** desde el celular, y registra cada recolección (GPS, QR del talonario, ítems/bolsas/peso,
foto, firma del responsable), generando el **troquel digital**. Captura **sin señal** y **sincroniza**
al volver, sin duplicar (idempotencia por UUID de cliente). Correcciones post-firma con aprobación de un
segundo Administrativo; original inmutable.

**Enfoque técnico**: en el **back**, la familia **Pickup** (6 tablas) con UUID **generado en cliente**
(ADR-0007) y endpoints de **sync idempotentes**; el **troquel** se genera en un **job** (queue
database) con correlativo bajo **lock pesimista** (`pickup_code_sequences`), PDF a **S3**, hash SHA-256
(S29) y email; el endpoint **F1** expone la ruta del día del chofer (`route.view_own`). Servicios en el
namespace **`App\Services\Trazabilidad`** (Constitución Art. IX). En el **front**, PWA con
`vite-plugin-pwa` + **IndexedDB (Dexie)** + service worker + cola de sync + **layout mobile-first**
(ADR-0026), sobre **HTTPS** (ADR-0025), manteniendo auth Sanctum cookie-based.

## Technical Context

**Language/Version**: PHP 8.2+ (back) · TypeScript/Vue 3 (front PWA).

**Primary Dependencies**: back — Laravel 12, `owen-it/laravel-auditing`, **+ librería de PDF para el
troquel (PENDIENTE ADR — ver Constitution Check)**. front — `vite-plugin-pwa`, **Dexie** (IndexedDB),
service worker/Workbox (ADR-0006). Auth Sanctum cookie-based sin cambios (ADR-0025).

**Storage**: MySQL `sana` (familia Pickup) + **S3 o compatible** para fotos y PDFs de troquel
(Constitución Art. I). `QUEUE_CONNECTION=database` (job de troquel). Cliente: **IndexedDB** (cola
offline).

**Testing**: PHPUnit (back) + Vitest (front). Gating de SANA-4 (flujo §410-421 + Constitución Art. IV):
idempotencia de sync, conflictos, **inmutabilidad** del Pickup completado, TRQ con lock pesimista,
cadena de correcciones, aislamiento multi-tenant, **segregación de funciones** en la aprobación.

**Target Platform**: API REST (servidor Linux) + PWA instalable en el navegador del celular del chofer.

**Project Type**: web service (back) + PWA (front). Back por bounded context; servicios en
`App\Services\Trazabilidad` (Art. IX).

**Performance Goals**: descarga de ruta del turno ≈ <300KB (S16, ADR-0006) en <10s (SC-001).

**Constraints**: UUID **del cliente** en entidades offline (ADR-0007); endpoints de sync
**idempotentes** (mismo UUID → 200); Pickup completado **inmutable** (Art. V); troquel **inmutable**;
GPS sólo en taps explícitos (no background); HTTPS obligatorio para PWA/SW (ADR-0025); operador activo
fijo durante el turno.

**Scale/Scope**: MVP. Ruta típica ~15 paradas (S16); jornadas intra-día (S19).

## Constitution Check

*GATE: evaluado pre-diseño y re-evaluado post-diseño (Phase 1).*

| Artículo | Requisito | Estado | Nota |
|---|---|---|---|
| I — Stack | Laravel 12 / MySQL / queue DB / **S3** / sin deps fuera de lista sin ADR | ✅ PASS | S3 ya está en la lista (PDFs/fotos/troqueles). Librería de PDF del troquel resuelta por **ADR-0027** (`barryvdh/laravel-dompdf`). Front: vite-plugin-pwa + Dexie ya justificados por ADR-0006 |
| II — Arquitectura | FormRequest → Controller → Service → Model → Resource; Jobs para diferibles | ✅ PASS | Troquel en Job (queue); sync en services idempotentes; `DB::transaction` |
| III — UUIDs offline | dos IDs (id + uuid cliente) en entidades offline | ✅ PASS (aplica) | Pickup/PickupItem/PickupAttachment/PickupCorrection **aceptan** el uuid del cliente (ADR-0007), no lo autogeneran |
| IV — Tests | aislamiento multi-tenant + permisos + reglas de estado + offline | ✅ PASS | Set de gating del flujo §410-421 |
| V — Reglas de negocio | Pickup completado inmutable; corrección con aprobación; CAA; troquel inmutable + PDF hijo; regla 24h | ✅ PASS | Centrales en esta feature |
| VI — Convenciones | inglés/español, permiso por permiso, Pint, UTC, DECIMAL(10,7) | ✅ PASS | error `{code,message}` |
| VII — Git y PRs | branch `feature/SANA-N-*` | ✅ PASS | Branch correcta |
| VIII — Won't Have | sin GPS continuo, sin firma AFIP/blockchain, sin app nativa | ✅ PASS | Firma = SHA-256 + timestamp (S29); captura GPS en taps |
| IX — Agentes V2 | Services en namespaces extraíbles | ✅ PASS | SANA-4 puebla `App\Services\Trazabilidad` |
| X — SDD | flujo spec-kit | ✅ PASS | Esta es la Phase 1 |

**Resultado:** sin gates abiertos. El único gate (Art. I — librería de PDF del troquel) quedó resuelto
por **ADR-0027** (`barryvdh/laravel-dompdf`). El diseño de datos/sync/F1 nunca dependió de esto; ahora
F5 también está desbloqueado.

## Project Structure

### Documentation (this feature)

```text
.specify/specs/004-pwa-recolector-pickup/
├── plan.md          # Este archivo (Phase 1)
├── research.md      # Phase 0 — decisiones consolidadas (ADR-0006/0007/0025/0026 + flujo)
├── spec.md
├── data-model.md    # Phase 1 — familia Pickup reconciliada
├── quickstart.md    # Phase 1 — setup + flujo de validación
├── checklists/requirements.md
└── contracts/       # Phase 1 — contratos REST (F1 + sync + correcciones)
```

### Source Code

```text
# sana-back (API + troquel)
app/
├── Http/Controllers/Api/Trazabilidad/   # ChoferRouteController (F1), PickupSyncController, PickupCorrectionController
├── Http/Requests/Trazabilidad/          # Sync/correction requests (validan uuid cliente + payload)
├── Http/Resources/                       # PickupResource, ChoferRouteResource (F1)
├── Services/Trazabilidad/                # PickupSyncService, TroquelService, PickupCorrectionService
├── Jobs/                                 # GenerateTroquelJob (PDF + hash + S3 + email)
└── Models/                               # Pickup, PickupItem, PickupAttachment, PickupCorrection, PickupTag, PickupCodeSequence
database/migrations/                      # 6 tablas de la familia Pickup
tests/Feature|Unit/Trazabilidad/

# sana-front (PWA)
src/features/recolector/
├── layout/        # RecolectorLayout (mobile-first, ADR-0026)
├── service/       # api + sync queue
├── offline/       # Dexie stores + service worker (vite-plugin-pwa)
└── views/         # turno, ruta del día, parada (registro/firma), cola de sync
```

**Structure Decision**: back modular por bounded context; **Trazabilidad** se inaugura en
`App\Services\Trazabilidad` (Art. IX). Entidades offline con UUID de cliente (ADR-0007). Front: PWA
dedicada bajo `features/recolector` con su propio layout (ADR-0026), un solo build.

## Complexity Tracking

| Violation / Gate | Why Needed | Resolución |
|---|---|---|
| **Librería de PDF para el troquel** (dep fuera de la lista del Art. I) | El troquel es un PDF inmutable con valor legal (F5) | **RESUELTO — ADR-0027**: `barryvdh/laravel-dompdf` (PHP puro, sin Chromium/Node; el troquel es un documento estructurado simple y el pipeline F5 ya estaba escrito sobre DomPDF). `spatie/laravel-pdf` descartado por exigir Chromium headless en el worker (choca con MVP/infra propia S33) |
