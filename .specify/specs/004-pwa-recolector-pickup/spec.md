# Feature Specification: PWA del Recolector — recolección con troquel digital (SANA-4)

**Feature Branch**: `feature/SANA-4-pwa-recolector`

**Created**: 2026-06-04

**Status**: Draft

**Input**: User description: "SANA-4 PWA del Recolector: app móvil offline-first donde el chofer (rol Recolector) ve su ruta del día y ejecuta la recolección de residuos patogénicos, con troquel digital. Flujos F1–F5 documentados en docs/01-disenar/flujos/sana-4-pwa-recolector.md."

## User Scenarios & Testing *(mandatory)*

Actor principal: el **Recolector** (chofer), en terreno, desde su celular. Usa la app instalada desde
el navegador (no app store). Trabaja con y sin señal. El **GeneratorResponsible** (responsable de la
sucursal) **firma** la recolección en el dispositivo del chofer. El **Administrativo** interviene sólo
en las correcciones post-firma (aprueba/rechaza).

### User Story 1 - Ver la ruta del día e iniciar el turno (Priority: P1)

El Recolector abre la app, inicia su turno y ve la **ruta del día** que el Administrativo le publicó:
la lista ordenada de paradas (sucursales), con dirección, ubicación, ventana horaria y tipos de
residuo esperados. La ruta y los datos necesarios quedan disponibles aunque después pierda señal.

**Why this priority**: es el cimiento (sin la ruta cargada, no hay nada que ejecutar) y entrega valor
demostrable por sí solo: el chofer "ve su ruta" en el celular. Cierra el extremo que hoy falta del
flujo de planificación (SANA-3 deja la ruta publicada; acá el chofer la consume).

**Independent Test**: con una ruta publicada y asignada al chofer, iniciar turno con conectividad y
verificar que ve sus paradas en orden; luego, sin señal, que sigue viéndolas.

**Acceptance Scenarios**:

1. **Given** una ruta publicada y asignada al Recolector para hoy, **When** inicia turno con
   conectividad, **Then** ve la lista de paradas en orden con los datos para operar (sucursal,
   ubicación, ventana, tipos esperados).
2. **Given** que ya inició turno y descargó la ruta, **When** pierde la señal, **Then** sigue viendo la
   ruta y sus paradas sin conexión.
3. **Given** que el Recolector no tiene ninguna ruta asignada para hoy, **When** inicia turno, **Then**
   ve un mensaje claro de "no tenés rutas asignadas para hoy".
4. **Given** que no hay conectividad al iniciar turno por primera vez, **When** intenta iniciar, **Then**
   se le indica que la descarga inicial de la ruta requiere conexión.

---

### User Story 2 - Ejecutar una recolección y emitir el troquel (Priority: P1)

En cada parada, el Recolector registra el retiro: marca la llegada, identifica las bolsas (escaneo del
QR del talonario), carga los tipos de residuo, cantidad de bolsas y peso, saca foto(s), el responsable
de la sucursal **firma**, y completa la parada. El sistema emite el **troquel digital** (comprobante con
valor legal) asociado a esa recolección.

**Why this priority**: es la razón de ser de la app — la trazabilidad del retiro y el comprobante.

**Independent Test**: en una parada, completar el registro con firma y verificar que la recolección
queda completada y que se genera el troquel con su código único.

**Acceptance Scenarios**:

1. **Given** una parada de la ruta, **When** el Recolector marca llegada (se registra ubicación y
   hora), carga ítems/bolsas/peso, adjunta foto y el responsable firma, **Then** la parada queda
   **completada** y se emite el **troquel digital** con un **código único** y un comprobante
   **inmutable** (firma + ubicación + hora).
2. **Given** una recolección completada, **When** se consulta el troquel, **Then** muestra ubicación de
   llegada, bolsas, peso, foto(s), firma del responsable, ubicación/hora de cierre y el código.
3. **Given** una recolección completada, **When** se intenta modificarla directamente, **Then** el
   sistema lo impide (es inmutable; sólo se corrige por el flujo de corrección).

---

### User Story 3 - Operar sin señal y sincronizar al volver (Priority: P2)

El Recolector ejecuta recolecciones **sin conexión**; quedan guardadas en el dispositivo y se
**sincronizan automáticamente** al recuperar señal, sin duplicarse.

**Why this priority**: es el diferencial offline-first (zonas sin cobertura). Depende de US1/US2.

**Independent Test**: completar una o varias recolecciones offline, recuperar señal y verificar que
todas suben una sola vez (sin duplicados) y recién entonces obtienen su código de troquel.

**Acceptance Scenarios**:

1. **Given** una recolección completada sin señal, **When** se recupera la conectividad, **Then** se
   sincroniza automáticamente y obtiene su código de troquel (que se asigna recién al sincronizar).
2. **Given** que una recolección ya se sincronizó, **When** el dispositivo reintenta enviarla, **Then**
   el sistema la reconoce como ya registrada y **no la duplica**.
3. **Given** varias recolecciones offline en cola, **When** vuelve la señal, **Then** se sincronizan
   todas y el Recolector ve el estado de cada una (sincronizada / pendiente / con conflicto).
4. **Given** una cola que no logra sincronizar por mucho tiempo, **When** pasan ~24h, **Then** la app
   alerta al Recolector de que hay recolecciones sin sincronizar.

---

### User Story 4 - Cancelar una parada (Priority: P2)

Cuando la recolección no se puede realizar (sucursal cerrada, sin residuos, acceso denegado, vehículo
incompatible, responsable ausente), el Recolector **cancela la parada** indicando el motivo.

**Why this priority**: caso real frecuente; sin esto la ruta queda inconsistente.

**Independent Test**: cancelar una parada con un motivo y verificar que queda cancelada, con su
registro de ubicación/hora, y **sin** troquel.

**Acceptance Scenarios**:

1. **Given** una parada, **When** el Recolector la cancela eligiendo un motivo, **Then** queda
   **cancelada** con motivo, ubicación y hora, y **no** se emite troquel.

---

### User Story 5 - Corrección de una recolección ya firmada (Priority: P3)

Si después de firmar se detecta un error (peso, bolsas), el **Administrativo** registra una
**corrección** que debe ser **aprobada por otro Administrativo**; la recolección original queda
intacta y la corrección genera un comprobante encadenado.

**Why this priority**: necesario para integridad/auditoría, pero de menor frecuencia y posterior al
flujo de campo.

**Independent Test**: crear una corrección sobre una recolección firmada, aprobarla con un segundo
usuario, y verificar que el original sigue inmutable y que la corrección queda registrada y aprobada.

**Acceptance Scenarios**:

1. **Given** una recolección firmada con un dato erróneo, **When** un Administrativo registra una
   corrección y **otro** la aprueba, **Then** la corrección queda aprobada, el original permanece
   inmutable y se genera un comprobante de corrección encadenado al original.
2. **Given** una corrección pendiente, **When** la registra y aprueba **la misma** persona, **Then** el
   sistema lo impide (segregación de funciones).

---

### Edge Cases

- **Responsable inactivo/ausente al firmar**: la app no ofrece firmantes no habilitados; si no hay
  responsable disponible, se resuelve por cancelación con motivo.
- **QR de talonario ya usado o perdido**: se detecta en la sincronización y se marca como conflicto
  para revisión, sin romper el resto de la cola.
- **Mismo retiro capturado dos veces** (doble tap / dos dispositivos): no genera duplicado.
- **Pérdida de señal a mitad de una parada**: la captura sigue localmente y sincroniza después.
- **Peso fuera de rango esperable**: se advierte al Recolector (warning), no bloquea.
- **CAA vencido** (operador o generador): bloquea la operación según las reglas de negocio.
- **Cambio de operador a mitad de turno**: no permitido; el operador activo queda fijo durante el turno.

## Requirements *(mandatory)*

### Functional Requirements

**Turno y ruta (US1)**

- **FR-001**: El sistema MUST permitir al Recolector iniciar turno y descargar su **ruta publicada del
  día** junto con los datos necesarios para operar offline (paradas/sucursales, responsables
  habilitados, tipos de residuo, identificadores de talonario).
- **FR-002**: El Recolector MUST poder ver las paradas **en orden**, con sucursal, ubicación, ventana
  horaria y tipos de residuo esperados.
- **FR-003**: Tras la descarga inicial, el sistema MUST permitir ver la ruta y sus paradas **sin
  conexión**.
- **FR-004**: El sistema MUST indicar claramente cuando el Recolector **no tiene rutas** para hoy, y
  cuando la descarga inicial **requiere conectividad**.
- **FR-005**: El Recolector MUST ver **únicamente su propia ruta** (no las de otros choferes) — permiso
  `route.view_own`.

**Recolección y troquel (US2)**

- **FR-006**: En cada parada, el sistema MUST permitir registrar: **llegada** (ubicación + hora),
  **identificación de bolsas** (escaneo de QR del talonario), **ítems** (tipo de residuo, cantidad de
  bolsas, peso), **foto(s)** y **firma del responsable** de la sucursal.
- **FR-007**: Al completar la parada con firma, el sistema MUST **emitir un troquel digital** con un
  **código único** y un comprobante **inmutable** (ubicación, hora, bolsas, peso, foto, firma).
- **FR-008**: El sistema MUST garantizar que una recolección completada es **inmutable**: no se edita
  directamente, sólo se corrige por el flujo de corrección (US5).
- **FR-009**: El **código del troquel** MUST asignarse **al sincronizar con el servidor**, nunca en la
  captura offline.

**Offline y sincronización (US3)**

- **FR-010**: El sistema MUST permitir **capturar recolecciones sin conexión** y guardarlas en el
  dispositivo.
- **FR-011**: El sistema MUST **sincronizar automáticamente** las recolecciones pendientes al recuperar
  conectividad, **sin duplicarlas** (reintentar el envío de una ya registrada no crea otra).
- **FR-012**: El sistema MUST mostrar el **estado de cada recolección** (sincronizada / pendiente / con
  conflicto) y **alertar** si hay pendientes sin sincronizar por ~24h.
- **FR-013**: Los **conflictos** detectados en la sincronización (p. ej. talonario ya usado) MUST
  marcarse para revisión sin frenar el resto de la cola.

**Cancelación (US4)**

- **FR-014**: El sistema MUST permitir **cancelar una parada** con un **motivo** (de una lista
  acotada), registrando ubicación y hora; una parada cancelada **no** emite troquel.

**Corrección post-firma (US5)**

- **FR-015**: El sistema MUST permitir a un Administrativo registrar una **corrección** de una
  recolección firmada, que requiere **aprobación de un Administrativo distinto** (segregación de
  funciones); el original permanece **inmutable** y la corrección queda **encadenada** a él.

**Acceso y plataforma**

- **FR-016**: El Recolector MUST acceder desde el **navegador del celular** con su **mismo usuario**
  (autenticación existente), e **instalar** la app en su pantalla de inicio.
- **FR-017**: El sistema MUST operar bajo el **operador activo del turno**, que **no cambia** durante el
  turno.

### Key Entities *(include if feature involves data)*

Modeladas en `docs/01-disenar/data-model.md` (familia Pickup). A crear en el back: Pickup, PickupItem,
PickupAttachment, PickupCorrection, PickupTag, PickupCodeSequence.

- **Pickup**: el evento de recolección en una parada (estado: pendiente → llegada → en curso →
  completada → cancelada). Lleva ubicación/hora de llegada y cierre, firma, y el código de troquel.
- **PickupItem**: detalle por tipo de residuo (cantidad de bolsas, peso) de un Pickup.
- **PickupAttachment**: foto(s) del retiro.
- **PickupTag**: etiqueta/QR del talonario pre-impreso (ciclo: emitida → asignada → usada → perdida).
- **PickupCorrection**: corrección post-firma con aprobación; encadenada al Pickup original.
- **PickupCodeSequence**: correlativo para asignar el código de troquel de forma única.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: El Recolector ve su ruta del día (≈15 paradas) en el celular en **menos de 10 segundos**
  desde que inicia turno con conectividad.
- **SC-002**: El 100% de las recolecciones capturadas **sin señal** se sincronizan al recuperar
  conectividad, **sin duplicados** (0 duplicados).
- **SC-003**: El 100% de las recolecciones **completadas y firmadas** generan su **troquel con código
  único**; ninguna recolección cancelada genera troquel.
- **SC-004**: Una recolección completada **nunca** se altera fuera del flujo de corrección (0 ediciones
  directas).
- **SC-005**: El Recolector puede **operar una parada completa sin conexión** (registro + firma) y
  retomar la ruta sin pérdida de datos.
- **SC-006**: Una corrección requiere **dos personas distintas** (registra una, aprueba otra) en el
  100% de los casos.

## Assumptions

- **Offline sólo Recolector (S13)**: el resto del sistema es online-only.
- **PWA desde navegador (S14)**: instalación desde el navegador, sin App Store / Play Store.
- **Jornadas intra-día (S19)**: el turno no cruza la medianoche.
- **Firma digital (S29)**: el comprobante se sella con hash + timestamp del servidor (no AFIP/blockchain).
- **Login requiere conectividad**: la descarga inicial de la ruta (inicio de turno) necesita señal;
  durante el recorrido puede estar offline (ADR-0006).
- **Tipos de residuo esperados por parada**: provienen de la sucursal (decisión P60 / `sucursal_residue_type`).
- **Decisiones de diseño previas**: ADR-0006 (offline-first PWA), ADR-0007 (UUIDs cliente), ADR-0025
  (acceso móvil HTTPS + cookie-based), ADR-0026 (shell mobile-first del Recolector).

## Dependencies

- **SANA-3**: la ruta del día debe estar **publicada y asignada** al chofer (ya implementado).
- **SANA-1/2**: identidad/auth, operadores, generadores/sucursales, vehículos, choferes, tipos de
  residuo (ya implementado). El pivote `sucursal_residue_type` (prep SANA-4) ya modelado.
- **Infra**: acceso móvil sobre **HTTPS** y almacenamiento de archivos (fotos/PDF) — ADR-0025.

## Out of Scope

- Recepción en planta y reconciliación de peso (SANA-5).
- Facturación y contratos (SANA-6).
- Reportes y portal del Generador (SANA-7).
- Tracking GPS continuo en background (sólo captura en eventos explícitos).
- App nativa / distribución por tiendas.
