# ADR-0026: Layout mobile-first dedicado para el Recolector, separado del AppShell de back-office

- **Estado:** Propuesta
- **Fecha:** 2026-06-04
- **Decisores:** Gastón (dev) + IA arquitecto (diseño SANA-4)

## Contexto

El front (`sana-front`) tiene un **`AppShell` de back-office**: sidebar fijo (`w-64`) con navegación por
secciones (Gestión, Planificación), pensado para Administrativo/Gerencia en escritorio. La PWA del
Recolector (ADR-0006) se usa en el **celular, en terreno**, a una mano, con foco en un **flujo lineal
por parada** (F1–F5: iniciar turno → recorrer paradas → capturar el pickup → sincronizar), no en
navegar secciones. Reusar el AppShell desktop es inadecuado (sidebar, densidad de info, navegación que
el chofer no necesita). Hay que decidir el layout del área `/recolector`. Restricciones: S14 (PWA en
navegador móvil), S19 (jornadas intra-día), flujo SANA-4.

## Opciones consideradas

| Opción | Pros | Contras |
|---|---|---|
| **A. Reusar AppShell con CSS responsive** (ocultar el sidebar en mobile) | Un solo shell | Mezcla dos UX opuestas (navegación de back-office vs flujo de terreno); el AppShell se llena de condicionales; alto riesgo de regresión en back-office |
| **B. Layout mobile-first dedicado para `/recolector`** (sin sidebar, header mínimo, targets táctiles), separado del AppShell, dentro del **mismo** front | UX correcta para terreno; no toca el back-office (cero regresión); comparte auth/store/cliente HTTP/build | Un layout más para mantener |
| **C. SPA / build separada para el Recolector** | Aislamiento total | Sobre-ingeniería: duplica auth, store, cliente HTTP y build; el front ya resuelve todo eso una vez |

## Decisión

**Opción B.** Un **layout mobile-first propio** para el área `/recolector` (p. ej. `RecolectorLayout`),
**separado del `AppShell`** de back-office, **dentro del mismo `sana-front`** (misma auth, store
Pinia, cliente HTTP y build). El componente raíz elige el layout según la ruta (las rutas del
Recolector usan el layout del Recolector; el resto, el AppShell). Sin sidebar; navegación táctil;
estados de conectividad/sync visibles.

## Consecuencias

- Se introduce una variante de shell: el `meta` de ruta (o el componente raíz) distingue **shell
  back-office** vs **shell recolector**. El `meta.shell` actual evoluciona a "qué layout" en vez de
  booleano, o se agrega `meta.layout`.
- **No se modifica el `AppShell` existente** → sin riesgo de romper el back-office ya entregado.
- Tailwind **mobile-first**; botones/targets grandes (uso con guantes, una mano); tipografía legible al
  sol. El layout muestra **banner de offline / cola de sync pendiente** (insumo de ADR-0006).
- El Recolector **no ve** la navegación de back-office: ya lo garantiza la autorización por permiso
  (`route.view_own` vs los `*.view` del Admin), y el layout lo refuerza visualmente.
- Se mantiene **una sola SPA y un solo build** (no se fragmenta el front); la PWA/service worker
  (ADR-0006) cachea el shell del Recolector.
- Costo asumido: un layout adicional a mantener, justificado por la UX divergente terreno vs oficina.

## Referencias

- ADR-0006 (PWA offline-first del Recolector), ADR-0025 (acceso móvil HTTPS).
- Supuestos S14 (PWA navegador), S19 (jornadas intra-día).
- Flujo `docs/01-disenar/flujos/sana-4-pwa-recolector.md` (F1–F5).
- `sana-front`: `src/shared/components/AppShell.vue` (shell de back-office actual),
  `src/features/recolector/` (placeholder), `src/router/index.ts` (`meta.shell`).
