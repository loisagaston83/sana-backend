# Quickstart — SANA-4 PWA del Recolector

Setup y validación end-to-end. Asume SANA-1/2/3 funcionando (auth, datos maestros, rutas publicadas) y
una ruta del día **publicada y asignada** a un chofer.

## Backend (`sana-back`)

```bash
php artisan migrate                       # 6 tablas de la familia Pickup
php artisan db:seed --class=PermissionSeeder   # incluye pickup_correction.* (nuevos) — ver contracts
php artisan db:seed --class=RoleSeeder
php artisan permission:cache-reset

# Storage de fotos/PDF: configurar disco S3 (o compatible) en filesystems.php / .env
# Queue del troquel:
php artisan queue:work                    # procesa GenerateTroquelJob
```

> Prerequisito de implementación: **ADR de la librería de PDF** del troquel (gate del plan) antes de F5.

## Frontend PWA (`sana-front`)

```bash
npm i -D vite-plugin-pwa     # + dexie (IndexedDB)
# configurar vite-plugin-pwa (manifest + service worker) y el RecolectorLayout (ADR-0026)
npm run dev                  # sobre HTTPS (ADR-0025) para device real
```

**Acceso desde el celular (ADR-0025):** HTTPS sobre dominio alcanzable (túnel/cert), nunca IP/HTTP. El
chofer abre la URL, se loguea (mismo usuario Recolector), `landing.ts` lo manda a `/recolector`, y
"Agregar a inicio" instala la PWA.

## Flujo de validación

Usuario: `recolector@sana.local` (rol Recolector), con una ruta publicada asignada.

1. **F1 — inicio de turno** (con señal): `GET /me/route-today` → ve sus paradas en orden + datos para
   offline. Cortar la señal → sigue viendo la ruta.
2. **F2 — recolección**: en una parada, marcar llegada (GPS), escanear QR, cargar ítems/bolsas/peso,
   foto, firma del responsable, completar.
3. **F3 — offline + sync**: hacer el paso 2 **sin señal** → queda en cola local; recuperar señal →
   `POST /pickups` sincroniza, **sin duplicar** (reenviar el mismo `uuid` → 200), y el job asigna el
   **código TRQ** + PDF.
4. **F2b — cancelar**: cancelar una parada con motivo → queda cancelada, sin troquel.
5. **F4 — corrección**: un Admin registra una corrección; **otro** Admin la aprueba (la misma persona →
   error de segregación); el pickup original permanece inmutable.

## Casos de error a validar (gating — flujo §410-421 / Constitución Art. IV)

| Escenario | Esperado |
|---|---|
| Reenviar un pickup ya sincronizado (mismo uuid) | 200, sin duplicado |
| Editar un pickup completado | bloqueado (`pickup.immutable`) |
| Talonario ya usado | conflicto marcado, no frena la cola (`pickup.tag_used`) |
| CAA vencido | `pickup.caa_expired` |
| Aprobar corrección con el mismo usuario que la pidió | `correction.same_user` (segregación) |
| Dos jobs concurrentes asignando TRQ | nunca el mismo código (lock pesimista) |
| Chofer de operador X ve/crea pickups de Y | bloqueado (multi-tenant) |
| Sin auth / sin permiso | 401 / 403 |
