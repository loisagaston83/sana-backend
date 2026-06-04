# Feature Specification: Planificación de rutas (SANA-3)

**Feature Branch**: `feature/SANA-3-rutas-planificacion`

**Created**: 2026-06-04

**Status**: Draft

**Input**: User description: "SANA-3 Planificación de rutas: módulo de generación y publicación de rutas de recolección de residuos patógenos. El Administrativo crea plantillas recurrentes (RouteTemplate) y/o solicitudes bajo demanda (PickupRequest), de las que se generan rutas concretas del día (Route) con paradas en sucursales de generadores. El Admin asigna chofer y vehículo manualmente. Las rutas pasan por una máquina de estados (draft → published → in_progress → completed → closed) y se bloquean automáticamente 24h antes de su ejecución (lock window)."

## User Scenarios & Testing *(mandatory)*

Actor principal: el **Administrativo** (back-office del operador), que planifica y publica las rutas
del día. La ruta publicada queda disponible para el **Recolector** asignado (su ejecución es SANA-4,
fuera de alcance acá). El **Generador** origina solicitudes bajo demanda (en SANA-3 las registra y
asigna el Administrativo).

### User Story 1 - Planificar y publicar la ruta del día (Priority: P1)

El Administrativo arma una ruta concreta para una fecha: elige la planta destino, agrega las paradas
(sucursales de generadores) en un orden, asigna chofer y vehículo, y la publica. Al publicar, la ruta
queda bloqueada y disponible para el chofer asignado.

**Why this priority**: Es el corazón del módulo y el MVP demostrable. Sin esto, no hay ruta que el
chofer pueda ejecutar (SANA-4). Las plantillas y las solicitudes bajo demanda son aceleradores de
este mismo flujo, no sustitutos.

**Independent Test**: Crear una ruta ad-hoc con paradas, asignarle chofer y vehículo válidos, y
publicarla; verificar que pasa de borrador a publicada y que sus datos quedan disponibles para el
chofer. Entrega valor por sí sola (rutas manuales publicables) sin plantillas ni solicitudes.

**Acceptance Scenarios**:

1. **Given** una ruta en borrador con al menos una parada, chofer y vehículo asignados, y CAA vigente
   del operador y de los generadores involucrados, **When** el Administrativo la publica, **Then** la
   ruta queda en estado publicada, con su fecha/hora de bloqueo registrada, y es visible para el
   chofer asignado.
2. **Given** una ruta en borrador, **When** el Administrativo intenta publicarla sin chofer o sin
   vehículo asignado, **Then** el sistema rechaza la publicación e indica el dato faltante.
3. **Given** una ruta en borrador cuyo operador tiene el CAA vencido, **When** se intenta publicar,
   **Then** el sistema rechaza la publicación e indica el motivo regulatorio (CAA vencido).
4. **Given** una ruta ya publicada, **When** el Administrativo intenta modificar sus paradas, chofer o
   vehículo, **Then** el sistema lo impide por estar fuera de la ventana editable.
5. **Given** una parada cuyo tipo de residuo no puede transportar el vehículo asignado o no puede
   tratar la planta destino, **When** se intenta publicar, **Then** el sistema rechaza la publicación
   e indica la incompatibilidad.

---

### User Story 2 - Plantillas recurrentes que generan rutas automáticamente (Priority: P2)

El Administrativo define una plantilla de ruta recurrente (días fijos de la semana, planta destino y
lista ordenada de paradas). El sistema genera automáticamente las rutas en borrador de los días que
correspondan, listas para que el Administrativo les asigne chofer/vehículo y las publique.

**Why this priority**: Cubre ~70% del volumen (agenda fija). Reduce el trabajo manual de la US1, pero
depende de que la US1 (crear/publicar ruta) exista.

**Independent Test**: Crear una plantilla activa con paradas y recurrencia semanal; verificar que el
sistema produce las rutas en borrador correspondientes a las fechas previstas, sin duplicar si el
proceso corre más de una vez.

**Acceptance Scenarios**:

1. **Given** una plantilla activa con recurrencia semanal y paradas definidas, **When** corre el
   proceso de generación, **Then** existe una ruta en borrador por cada fecha prevista dentro del
   horizonte de generación, con las paradas copiadas de la plantilla.
2. **Given** que ya existe la ruta de una fecha generada desde una plantilla, **When** el proceso de
   generación vuelve a correr, **Then** no se crea una ruta duplicada para esa fecha y plantilla.
3. **Given** una plantilla desactivada, **When** corre el proceso de generación, **Then** no se
   generan nuevas rutas a partir de ella.
4. **Given** una ruta generada desde una plantilla, **When** el Administrativo edita la plantilla
   (agrega/quita paradas), **Then** la ruta ya generada no se ve afectada.

---

### User Story 3 - Bloqueo automático 24h antes (lock window) (Priority: P2)

El sistema publica automáticamente las rutas en borrador cuando entran en la ventana de 24h previas a
su fecha de ejecución, sellando el momento de bloqueo. A partir de ahí la ruta no se edita.

**Why this priority**: Garantiza que el chofer reciba una ruta estable y que la planificación cierre a
tiempo sin depender de que el Administrativo publique manualmente cada ruta.

**Independent Test**: Tener rutas en borrador con distintas fechas; correr el proceso de bloqueo y
verificar que solo las que entran en la ventana de 24h pasan a publicadas, y que las que no cumplen
las precondiciones (p. ej. sin chofer o con CAA vencido) quedan en borrador marcadas para revisión.

**Acceptance Scenarios**:

1. **Given** una ruta en borrador apta cuya ejecución es dentro de 24h, **When** corre el proceso de
   bloqueo, **Then** la ruta pasa a publicada con su momento de bloqueo registrado.
2. **Given** una ruta en borrador cuya ejecución es a más de 24h, **When** corre el proceso de
   bloqueo, **Then** la ruta permanece en borrador.
3. **Given** una ruta en borrador dentro de la ventana de 24h que no cumple una precondición de
   publicación (sin chofer/vehículo, CAA vencido, incompatibilidad), **When** corre el proceso de
   bloqueo, **Then** la ruta permanece en borrador y queda señalada para revisión del Administrativo;
   el proceso no la fuerza a publicada.

---

### User Story 4 - Solicitudes de recolección bajo demanda (Priority: P3)

Se registran solicitudes de recolección puntuales de una sucursal (con urgencia y ventana horaria
preferida). El Administrativo las asigna a una ruta concreta, dejando registro del estado de la
solicitud.

**Why this priority**: Cubre el ~30% bajo demanda. Es complementario a la agenda fija y se apoya en
las rutas que ya existen (US1/US2).

**Independent Test**: Registrar una solicitud pendiente para una sucursal y asignarla a una ruta;
verificar que su estado pasa a asignada y queda vinculada a esa ruta.

**Acceptance Scenarios**:

1. **Given** una solicitud pendiente para una sucursal del operador, **When** el Administrativo la
   asigna a una ruta del mismo operador, **Then** la solicitud queda en estado asignada y vinculada a
   esa ruta.
2. **Given** una solicitud pendiente o asignada, **When** el Administrativo la cancela, **Then** la
   solicitud queda en estado cancelada.

---

### Edge Cases

- **Ruta sin paradas**: no puede publicarse.
- **Datos de otro operador**: chofer, vehículo, planta o sucursal que no pertenezcan al operador
  activo deben rechazarse al armar o publicar la ruta.
- **Generador suspendido o en prospect**: una parada en una sucursal cuyo generador no está activo
  debe señalarse y bloquear la publicación.
- **Doble publicación**: publicar una ruta ya publicada no debe duplicar efectos ni alterar el momento
  de bloqueo original.
- **Generación idempotente**: correr el proceso de generación o de bloqueo varias veces no debe
  producir rutas duplicadas ni doble publicación.
- **Plantilla con recurrencia vacía o inválida**: no debe generar rutas.
- **Transporte mixto de tipos de residuo (A+B+C)**: se permite en el MVP (ver Assumptions); si una
  jurisdicción lo restringiera, sería una validación adicional al armar la ruta.
- **Solicitud bajo demanda dentro de la ventana de 24h del día más cercano**: el tratamiento de
  urgencias dentro del bloqueo está fuera de alcance del MVP (ver Assumptions).

## Requirements *(mandatory)*

### Functional Requirements

**Rutas (Route)**

- **FR-001**: El sistema MUST permitir al Administrativo crear una ruta para una fecha y una planta
  destino del operador activo, en estado inicial borrador.
- **FR-002**: El sistema MUST permitir agregar, quitar y reordenar paradas de una ruta mientras esté
  en borrador; cada parada referencia una sucursal de un generador del operador activo.
- **FR-003**: El sistema MUST permitir asignar manualmente un chofer y un vehículo a la ruta; ambos
  deben pertenecer al operador activo.
- **FR-004**: El sistema MUST gobernar el ciclo de vida de la ruta mediante una progresión de estados
  borrador → publicada → en curso → completada → cerrada, en una sola dirección, sin permitir saltos
  ni reversas no autorizadas.
- **FR-005**: El sistema MUST impedir, al publicar una ruta, que se publique si: no tiene al menos una
  parada, no tiene chofer o vehículo asignado, el CAA del operador o de algún generador de las paradas
  está vencido, o el vehículo/planta no son compatibles con los tipos de residuo de las paradas.
- **FR-006**: El sistema MUST registrar el momento de bloqueo al pasar la ruta a publicada.
- **FR-007**: El sistema MUST impedir la edición de paradas, chofer y vehículo de una ruta que ya no
  esté en borrador.
- **FR-008**: El sistema MUST dejar disponibles los datos de la ruta publicada (paradas con sucursal,
  ubicación, orden, ventana horaria) para el chofer asignado.
- **FR-009**: El sistema MUST registrar en auditoría las transiciones de estado de la ruta.

**Plantillas recurrentes (RouteTemplate)**

- **FR-010**: El sistema MUST permitir crear plantillas de ruta recurrentes con planta destino, lista
  ordenada de paradas (sucursales) y una recurrencia semanal (días de la semana).
- **FR-011**: El sistema MUST permitir activar y desactivar una plantilla; una plantilla desactivada
  no genera nuevas rutas.
- **FR-012**: El sistema MUST generar automáticamente, dentro de un horizonte de generación, una ruta
  en borrador por cada fecha prevista por las plantillas activas, copiando sus paradas.
- **FR-013**: La generación MUST ser idempotente: repetir el proceso no debe crear rutas duplicadas
  para la misma plantilla y fecha.
- **FR-014**: Editar una plantilla MUST NOT alterar las rutas ya generadas a partir de ella.

**Bloqueo automático (lock window)**

- **FR-015**: El sistema MUST publicar automáticamente las rutas en borrador que entren en la ventana
  de 24h previas a su fecha de ejecución y cumplan las precondiciones de publicación (FR-005).
- **FR-016**: Si una ruta en borrador entra en la ventana de 24h pero no cumple una precondición, el
  sistema MUST dejarla en borrador y señalarla para revisión del Administrativo, sin forzar la
  publicación.
- **FR-017**: El proceso de bloqueo MUST ser idempotente: no debe re-publicar ni alterar rutas ya
  publicadas.

**Solicitudes bajo demanda (PickupRequest)**

- **FR-018**: El sistema MUST permitir registrar una solicitud de recolección para una sucursal del
  operador activo, con urgencia (normal/urgente) y ventana horaria preferida opcional, en estado
  pendiente.
- **FR-019**: El sistema MUST permitir asignar una solicitud pendiente a una ruta del mismo operador,
  dejándola en estado asignada y vinculada a esa ruta.
- **FR-020**: El sistema MUST permitir cancelar una solicitud pendiente o asignada.

**Multi-tenant y permisos**

- **FR-021**: Todas las operaciones MUST resolverse en el contexto del operador activo; ninguna debe
  exponer ni vincular datos de otro operador.
- **FR-022**: Las acciones de planificación y publicación MUST estar reservadas al rol con permisos de
  gestión de rutas (Administrativo); el chofer solo puede ver su propia ruta.

### Key Entities *(include if feature involves data)*

Modelado en detalle en `docs/01-disenar/data-model-sana-3.md`.

- **RouteTemplate**: plantilla recurrente; planta destino, recurrencia semanal, estado activo.
- **RouteTemplateStop**: parada de la plantilla; sucursal y orden de visita.
- **Route**: ruta concreta de una fecha; planta destino, chofer y vehículo asignados, estado del ciclo
  de vida, momento de bloqueo, origen (plantilla o ad-hoc).
- **RouteStop**: parada de la ruta concreta (congelada al generar); sucursal y orden. Es lo que
  consume el chofer.
- **PickupRequest**: solicitud bajo demanda; sucursal, urgencia, ventana preferida, estado y ruta
  asignada.

## Success Criteria *(mandatory)*

### Measurable Outcomes

- **SC-001**: El Administrativo puede armar y publicar una ruta de ~15 paradas (parada típica) en
  menos de 5 minutos.
- **SC-002**: El 100% de las rutas previstas por plantillas activas para el día siguiente se generan
  automáticamente, sin intervención manual, antes de la ventana de planificación.
- **SC-003**: Ninguna ruta con CAA vencido (del operador o de un generador), sin chofer/vehículo, o
  con incompatibilidad de tipos de residuo llega al estado publicada.
- **SC-004**: La ruta publicada y asignada a un chofer está disponible para ese chofer antes del
  inicio de su turno, en el 100% de los casos.
- **SC-005**: Re-ejecutar los procesos automáticos (generación y bloqueo) cualquier cantidad de veces
  no produce rutas duplicadas ni dobles publicaciones (0 duplicados).
- **SC-006**: El 100% de las transiciones de estado de una ruta quedan registradas en auditoría.

## Assumptions

- **Asignación manual (S34)**: el Administrativo asigna chofer y vehículo a mano; el sistema no sugiere
  ni optimiza la asignación en el MVP.
- **Recurrencia semanal (S35)**: las plantillas solo modelan recurrencia por días de la semana; no se
  modela quincenal ni mensual en el MVP (pendiente P21).
- **Una ruta por chofer por día (S17)** y **jornadas intra-día (S19)**: el lock de 24h asume que la
  jornada no cruza medianoche.
- **Planta destino fija (S28)**: se elige al planificar y no cambia durante la ejecución.
- **Transporte mixto permitido (S20)**: las jurisdicciones donde opera SANA permiten transportar A+B+C
  en el mismo viaje.
- **Horario exacto del bloqueo (P23, diferido)**: queda configurable; el proceso de bloqueo corre con
  una cadencia que tolera hasta ~1h de desfasaje respecto del instante exacto de las 24h.
- **Origen de las solicitudes bajo demanda**: en SANA-3 las registra y asigna el Administrativo; el
  autoservicio del Generador desde su portal queda fuera de alcance.
- **Tipos de residuo esperados por parada (gap a confirmar)**: el flujo del recolector (SANA-4) los
  toma del contrato del Generador, pero los contratos son SANA-6 y aún no existen. Supuesto MVP:
  derivarlos de los tipos de residuo habilitados del generador/sucursal. A confirmar antes de
  implementar.
- **Flujos de excepción diferidos**: desbloqueo de ruta publicada (P27), urgencias dentro de las 24h
  (P26/P28) y planificación tardía del Administrativo (P24) no se modelan en el MVP.
- **Decisiones de diseño previas**: este spec asume ADR-0023 (máquina de estados de Route) y ADR-0024
  (lock window + materialización) ya acordados.

## Dependencies

- **SANA-1 / SANA-2**: operadores, plantas, choferes, vehículos, generadores, sucursales, tipos de
  residuo y las relaciones de compatibilidad vehículo↔residuo y planta↔residuo deben existir.
- **Habilita**: SANA-4 (la PWA del Recolector consume la ruta publicada y sus paradas), y aguas abajo
  SANA-5/6/7.

## Out of Scope

- Ejecución del retiro / pickup y troquel digital (SANA-4).
- Recepción en planta y reconciliación (SANA-5).
- Contratos y facturación (SANA-6).
- Reportes y portal del Generador (SANA-7).
- Optimización automática de rutas o de asignación de chofer/vehículo.
