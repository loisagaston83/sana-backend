# ADR-0006: Offline-first para la vista del Recolector (PWA)

- **Estado:** Aceptada
- **Fecha:** 2026-05-19
- **Decisores:** Tech Lead

## Contexto

El Recolector (chofer) opera en zonas sin cobertura de red (subsuelos hospitalarios, zonas rurales de La Rioja). El sistema tiene que funcionar sin señal y sincronizar automáticamente al recuperar conectividad. Toda la evidencia del troquel (firma, GPS, foto, peso) debe capturarse aunque no haya red.

Supuestos S13 (offline solo para Recolector), S14 (PWA desde navegador, no app nativa).

## Opciones consideradas

**A. PWA con Service Worker + IndexedDB.** Solo la vista del Recolector. Resto del sistema online-only.

**B. App nativa (RN/Flutter).** Mejor experiencia pero +3-4 semanas, requiere App Store/Play Store, skills adicionales.

**C. Todo el sistema offline-first.** Operador, Admin, Gerencia también. Sobre-ingeniería: trabajan en oficina con WiFi.

## Decisión

**Opción A.** `vite-plugin-pwa` sobre Vue 3 para la vista del Recolector. IndexedDB (WatermelonDB o Dexie.js) para persistencia local. Queue de sync con retry y backoff.

## Consecuencias

- El chofer descarga la Route del día al iniciar turno (requiere conectividad al inicio, no durante).
- Los Pickups se capturan con UUID generado en cliente (ver ADR-0007), quedan en IndexedDB, se sincronizan al recuperar conectividad.
- Backend debe ser idempotente en todos los endpoints de sync.
- El código del troquel (`TRQ-...`) se asigna al sincronizar, no al capturar offline.
- iOS tiene limitaciones de GPS en background cuando el browser no está en foco. Mitigación: la captura GPS se hace en eventos explícitos (tap del chofer), no en background continuo.
- Si dos dispositivos capturan el mismo Pickup (edge case raro), el UUID único previene duplicados en el server.
- Supuesto S16: ruta típica < 20 paradas. Payload de descarga estimado ~300KB. Sin necesidad de lazy loading ni paginación.

## Referencias

- Skill `ejecutar-front` — sección PWA offline.
- ADR-0007 — UUIDs generados en cliente.
- Supuestos S13, S14, S16, S31.
- Riesgo R12 (conflictos de sync).
