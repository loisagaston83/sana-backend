# PR — feat(sana-4): back de la PWA del Recolector — familia Pickup, F1/F2/F4/F5

**Base:** `develop` ← **Head:** `feature/SANA-4-pwa-recolector`

## Qué

El backend de SANA-4 (PWA del Recolector): la familia **Pickup** y los endpoints para que
el chofer vea su **ruta del día**, sincronice **recolecciones con troquel digital**,
cancele paradas, y para que el Administrativo registre **correcciones** de recolecciones
ya firmadas (con aprobación de un segundo Administrativo).

## Por qué

SANA-4 es la ejecución en terreno (Refs: SANA-4). Cierra el extremo que SANA-3 deja
abierto —la ruta publicada— y materializa la trazabilidad fina con el troquel
(comprobante con valor legal: GPS + firma + foto + timestamp + hash).

## Cómo

- **ADR-0027**: PDF del troquel = `barryvdh/laravel-dompdf` (PHP puro, sin Chromium);
  cierra el único gate del Constitution Check.
- **Permisos** `pickup_correction.create` / `pickup_correction.approve` (Administrativo).
- **Familia Pickup**: 6 tablas (`pickups`, `pickup_items`, `pickup_attachments`,
  `pickup_corrections`, `pickup_tags`, `pickup_code_sequences`) + pivote
  `sucursal_residue_type` (P60). Modelos con **uuid de cliente** (ADR-0007) y **máquina de
  estados** (`status` no fillable; `completed`/`cancelled` inmutables, Art. V).
- **F1** `GET /me/route-today` (ruta del día del chofer; `route.view_own`).
- **F2** `POST /pickups` (sync idempotente por uuid) + `POST /pickups/{uuid}/attachments`.
- **F2b** `POST /pickups/{uuid}/cancel` (sin troquel).
- **F5** `GenerateTroquelJob`: TRQ con **lock pesimista** sobre `pickup_code_sequences`,
  SHA-256, PDF→disco (S3 en prod), email; render abstraído tras `TroquelRenderer`.
- **F4** correcciones: `PickupCorrectionService` con **segregación de funciones**
  (aprobador ≠ solicitante) + `GenerateCorrectionPdfJob` (PDF hijo encadenado).
- Servicios en `App\Services\Trazabilidad`. Errores de dominio autorrenderizados a
  `{ code, message }`.

## Cómo probarlo

- `php artisan migrate` (agrega 7 tablas) + `php artisan db:seed --class=RecolectorDemoSeeder`
  (ruta publicada de hoy para `chofer.a1@sana.local`) + `php artisan permission:cache-reset`.
- `php artisan test` → **582 passed** (incluye gating: idempotencia, inmutabilidad, TRQ con
  lock, segregación de funciones, aislamiento multi-tenant).

## Riesgos

- **7 migraciones nuevas** → correr `migrate` en el deploy. Para prod hace falta disco
  **S3** (`FILESYSTEM_DISK`) para fotos/PDFs.
- `barryvdh/laravel-dompdf` ya está en `composer.json`/`composer.lock`.
- El pivote `sucursal_residue_type` está **duplicado** con la rama
  `feature/SANA-4-sucursal-residue-types` → reconciliar al integrar esa rama.
- Riesgo acotado: feature nueva, sin tocar dominios de SANA-1/2/3.

## Checklist

- [x] Tests pasan localmente (582).
- [x] Cada endpoint nuevo tiene test feature.
- [x] Decisión técnica nueva → ADR-0027.
- [ ] `.env.example`: revisar `FILESYSTEM_DISK` / credenciales S3 para el troquel.
- [x] Migraciones probadas con `migrate` (+ `migrate:fresh` en la suite SQLite).
- [x] Pint pasa.
