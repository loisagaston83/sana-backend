# SANA-4 — PWA Recolector — Pickup con troquel digital

| Campo | Valor |
|---|---|
| **Ticket Jira** | SANA-4 |
| **Estado** | Diseño (depende de SANA-1 implementado y de confirmación de preguntas bloqueantes P1/P2/P3) |
| **Fase DDE** | Diseñar |
| **Versión del proyecto** | `sana-gaston` |
| **ADRs aplicables** | ADR-0001 (stack), ADR-0002 (Sanctum + Spatie), ADR-0003 (multi-tenant), ADR-0004 (Pickup-céntrico), ADR-0006 (offline-first solo Recolector), ADR-0007 (UUIDs en cliente) |
| **Constitución backend** | Artículos I, II, III (UUIDs offline), IV (tests), V (reglas de negocio críticas) |
| **Constitución frontend** | Artículos I, V (PWA offline solo Recolector), VI, VII |
| **Documento de contexto** | `CONTEXTO-SESION-GASTON.md` sección 8 |

---

## Convención sobre diagramas en `docs/01-disenar/flujos/`

> **Nota sobre formato (convención del proyecto).** Este documento incorpora diagramas Mermaid en el flujo F3 (recolección offline con sincronización diferida) por la cantidad de paths del flujo. Es la primera vez que se usa Mermaid en `docs/01-disenar/flujos/`. La convención adoptada para el proyecto es: **prosa numerada como base, Mermaid solo cuando un flujo tiene más de 4 paths distintos que un texto secuencial no captura bien**. El resto de los flujos del documento usan solo prosa.

---

## 1. Contexto y alcance

SANA-4 es la feature **central del MVP** y la que materializa las tres features mágicas para el pitch: trazabilidad fina (troquel digital con GPS + firma + foto + timestamp), impacto ambiental (los Pickups son el input de la conversión a adoquines) y reportes mensuales automáticos (los troqueles son la materia prima de los reportes). Es también la única feature del MVP que opera offline-first.

Cubre el ciclo completo de captura de una recolección en campo, desde que el Recolector inicia turno hasta que el troquel PDF queda emitido y enviado por email, incluyendo el caso de captura sin conectividad y la corrección post-firma con aprobación de Admin.

### Qué cubre

- **F1** — Inicio de turno del Recolector (descarga de ruta del día)
- **F2** — Recolección en campo con conectividad
- **F3** — Recolección offline con sincronización diferida
- **F4** — Corrección post-firma con aprobación
- **F5** — Generación del troquel PDF (job asíncrono)

### Qué NO cubre

- Planificación de rutas (`RouteTemplate`, `Route`, `PickupRequest`) → **SANA-3**
- Recepción en planta y reconciliación de peso → **SANA-5**
- Facturación contractual basada en Pickups → **SANA-6**
- Reportes mensuales agregados → **SANA-7**
- Portal del Generador donde el Pickup queda visible para el cliente → **SANA-9**

### Dependencias

SANA-4 depende de SANA-1 (Auth + multi-tenant) implementado y de las entidades maestras (Generador, GeneratorResponsible, Chofer, Vehículo, ResidueType) cargadas en el sistema. También asume que **SANA-3 está al menos parcialmente implementado** para que existan Rutas asignadas al Recolector. Si SANA-3 no está listo, se puede simular con seeds o un endpoint de admin que asigne Rutas manualmente.

---

## 2. Conceptos clave del flujo

Antes de los sub-flujos, conviene fijar el vocabulario del dominio. Estos conceptos están en `data-model.md` y en el contexto sección 5, pero acá quedan consolidados para que el lector del flujo no tenga que ir y volver:

| Concepto | Definición |
|---|---|
| **Pickup** | El acto de recolección — la visita del Chofer a una sucursal del Generador. Es la entidad raíz del agregado (ADR-0004). Estados: `pending → arrived → in_progress → completed → cancelled` |
| **PickupItem** | Cada contenedor específico recolectado dentro de una visita. Un Pickup puede tener N PickupItems de tipos de residuo distintos. Es la unidad de trazabilidad individual (= "Lote" en el vocabulario futuro de agentes V2, ver `agentes/mapeo-pickup-lote.md`) |
| **PickupTag** | El QR pre-impreso del talonario. Ciclo: `issued → assigned → used → lost`. Una PickupTag se asigna previamente a un Generador (logística de talonarios) y se "usa" al ser escaneada durante un Pickup |
| **PickupAttachment** | Foto del contenedor en el momento de la recolección. Al menos 1 obligatoria por Pickup. Almacenada en S3 con URL firmada |
| **PickupCorrection** | Solicitud de corrección de un Pickup ya inmutable. Estados: `pending_approval → approved \| rejected`. Genera PDF hijo encadenado al original |
| **GeneratorResponsible** | Persona del Generador habilitada a firmar troqueles. Solo los `active` pueden firmar |
| **`immutable_at`** | Timestamp del servidor que sella el Pickup como inmutable. Una vez seteado, ninguna mutación es posible salvo vía PickupCorrection |
| **Código TRQ** | Identificador único del troquel. Formato: `TRQ-{YYMMDD}-{NNNN}`. Correlativo por operador por día. **Asignado al sincronizar, nunca al capturar offline** |
| **UUID cliente** | UUID v4 generado en el dispositivo para Pickup, PickupItem, PickupAttachment y PickupCorrection. Garantiza idempotencia en sync (ADR-0007) |

---

## 3. Flujo F1 — Inicio de turno del Recolector

**Actor:** Recolector (Chofer)
**Precondición:** logueado vía SANA-1, con conectividad al iniciar turno

### Happy path

1. Recolector abre la app móvil (PWA instalada o vía navegador) y completa el login
2. Sistema lo redirige a `/recolector` por su rol principal (ver SANA-1 F1)
3. App descarga del backend la ruta del día asignada al Recolector: paradas con nombre, dirección, GPS, tipos de residuo esperados, ventana horaria
4. App descarga datos necesarios para operar offline: datos básicos de los Generadores y sus sucursales, lista de GeneratorResponsibles habilitados, PickupTags pre-asignadas a los Generadores que va a visitar, catálogo de `residue_types`
5. Datos guardados en IndexedDB vía Dexie en stores separados (`routes`, `pickup_tags`, `generators`, `responsibles`, `residue_types`)
6. Recolector tap "Iniciar turno" y queda en la vista de la primera parada

### Reglas críticas

- **La descarga inicial requiere conectividad**. Sin señal al inicio: la app intenta usar la última ruta descargada en el dispositivo y muestra banner indicando "Trabajando con la ruta del día YYYY-MM-DD"
- **GPS solo se captura en eventos explícitos** (tap del Recolector), nunca en background — restricción de iOS para PWAs
- **El operador activo queda fijo durante el turno** (ver decisión cerrada en sección 9)
- Permiso requerido para acceder a `/recolector`: `route.view_own`
- La descarga inicial incluye datos sensibles del Generador (CUIT, dirección, responsables) — el aislamiento multi-tenant se garantiza en el endpoint vía `ResolveOperator`

### Flujos alternativos

| Caso | Comportamiento |
|---|---|
| **Sin señal al iniciar turno** | App usa última ruta descargada, banner permanente "Sin conexión — operando con ruta cacheada del DD/MM/YYYY". Si no hay ruta cacheada, mensaje informativo: "No se puede iniciar turno sin conectividad por primera vez" |
| **Sin ruta asignada para hoy** | Mensaje: "No tenés rutas asignadas para hoy. Contactá al coordinador" |
| **Ruta cambia mid-turno** (Admin la modifica desde el panel) | Al próximo evento de sync, app detecta el cambio y notifica al Recolector con banner: "La ruta del día fue modificada. Tocá acá para ver los cambios" — los Pickups ya capturados no se afectan |
| **Recolector con licencia vencida** | El backend rechaza la descarga de ruta con error de policy. Mensaje: "Tu licencia de conducir está vencida. Contactá al administrador" |

---

## 4. Flujo F2 — Recolección en campo (happy path online)

**Actor:** Recolector en campo
**Precondición:** turno iniciado, parada activa seleccionada, conectividad disponible

### Happy path

1. Recolector llega a la sucursal y tap "Iniciar parada" en la app
2. App registra GPS de arrival usando timestamp del servidor (request inmediata si hay señal)
3. Sistema actualiza el Pickup en estado `arrived`
4. Recolector escanea el QR del PickupTag del talonario del Generador
5. App valida que el PickupTag está en estado `assigned` y pertenece a este Generador (validación local contra los datos cacheados)
6. App muestra detalle de la parada: tipos de residuo esperados según el contrato del Generador
7. Recolector ingresa los PickupItems uno por uno: por cada contenedor selecciona tipo de residuo y registra peso declarado
8. Recolector saca foto del estado del contenedor (asociada al PickupItem o al Pickup, según volumen — ≥1 foto por Pickup obligatoria)
9. Recolector busca al GeneratorResponsible designado en una lista filtrada (solo los `active` aparecen)
10. El Responsible firma en canvas HTML5 con dedo o stylus
11. Recolector tap "Completar recolección"
12. App registra GPS de completion con timestamp del servidor y envía POST al backend
13. Backend:
    - Setea Pickup en estado `completed`
    - Setea `immutable_at` con timestamp del servidor
    - Asigna código TRQ con lock pesimista sobre `pickup_code_sequences` (ver F5)
    - Dispara `PickupCompletedEvent`
    - Job `GenerateTroquelJob` arranca asíncrono (ver F5)

### Reglas críticas

Estas reglas vienen del Artículo V de la constitución del backend y son **no negociables**:

- **GPS arrival Y completion son ambos obligatorios** — sin ellos, no se puede completar el Pickup
- **Al menos una foto obligatoria** por Pickup
- **Firma obligatoria** de un GeneratorResponsible designado y en estado `active`
- **Timestamp del servidor, nunca del dispositivo** (el reloj del dispositivo puede estar adulterado)
- **Una vez `immutable_at` seteado, el Pickup es inmutable** — cualquier modificación posterior pasa por PickupCorrection (F4)
- **El código TRQ se asigna al sincronizar, nunca al capturar offline** (ADR-0007 + Artículo V)
- **Solo GeneratorResponsibles en estado `active` pueden firmar** — los `inactive` no aparecen en la lista
- **PickupTag se marca como `used`** al completarse el Pickup, no antes
- El Pickup hereda `operator_id` del Recolector y del Generador (deben coincidir — si no coinciden, el backend rechaza)

### Flujos alternativos

| Caso | Comportamiento |
|---|---|
| **QR no escanea** (tag dañado, cámara mala) | Opción de entrada manual del código del PickupTag con justificación de texto libre obligatoria. Queda registrado en `pickup.manual_tag_entry_reason` |
| **PickupTag ya está en estado `used`** | Error: "Este talonario ya fue utilizado en otra recolección". Se exige escanear/ingresar otro. El intento queda auditado |
| **PickupTag pertenece a otro Generador** | Error con mensaje claro. No se permite continuar |
| **GeneratorResponsible no figura como `active`** | No aparece en la lista. Si el Recolector insiste (porque la persona está físicamente ahí), opción de cancelar el Pickup con motivo "responsable no habilitado" — esto crea Pickup en `cancelled` y requiere intervención del Admin |
| **Peso declarado fuera de rangos esperables** (ver sección 9) | Warning visual pero permite continuar — el rango exacto está pendiente |
| **Recolector cancela el Pickup** (sucursal cerrada, residuo no listo, acceso denegado) | Ver F2b abajo |
| **Pierde señal mid-recolección** | Ver F3 (recolección offline) — la app cambia a modo offline transparentemente |

### F2b — Cancelación de Pickup en campo

Sub-flujo dentro de F2 para los casos en que el Recolector llega a la sucursal pero la recolección no se puede ejecutar.

**Casos típicos:**
- Sucursal cerrada fuera de ventana horaria comprometida
- Residuo no listo / no disponible
- Acceso denegado por el Generador
- Vehículo no apto para el tipo de residuo encontrado (ej. tipo incompatible)

**Happy path:**
1. Recolector tap "Cancelar parada" desde la vista de parada activa
2. App muestra lista de motivos predefinidos + campo de texto libre para detalle
3. Recolector selecciona motivo, agrega detalle, opcionalmente foto (recomendado pero no obligatorio en cancelación)
4. App registra GPS y timestamp del servidor
5. Sistema crea Pickup en estado `cancelled` con motivo y detalle, **sin troquel emitido**
6. Recolector continúa con la siguiente parada

**Reglas críticas:**
- Un Pickup `cancelled` **no genera troquel** ni email al Generador
- Pero sí queda registrado para reportes (impacta KPIs de cumplimiento de ruta)
- El motivo de cancelación es auditable y se reporta al coordinador
- Una cancelación frecuente del mismo Generador es señal para Admin (no automatizada en MVP, pero los datos quedan para futuras alertas)

---

## 5. Flujo F3 — Recolección offline con sincronización diferida

**Actor:** Recolector sin conectividad
**Precondición:** turno iniciado y ruta descargada antes de perder señal

Este es el flujo más complejo de SANA-4 porque combina la captura local con la sincronización posterior, que puede tener múltiples desenlaces. Por eso usa diagramas Mermaid además de prosa.

### Diagrama F3.1 — Captura en modo offline (dominio: dispositivo)

```mermaid
flowchart TD
    A[Recolector llega a sucursal] --> B{Hay señal?}
    B -->|Sí| C[Ir a F2 happy path]
    B -->|No| D[Modo offline activado<br/>Banner persistente]
    D --> E[Captura local en IndexedDB]
    E --> F[Genera UUID cliente para Pickup]
    F --> G[Registra PickupItems<br/>Foto guardada como blob<br/>Firma como base64<br/>GPS capturado en tap]
    G --> H[Pickup queda en IndexedDB<br/>synced: false<br/>Estado local: completed]
    H --> I{Próxima parada}
    I -->|Sigue offline| E
    I -->|Recupera señal| J[Trigger sync<br/>Ver Diagrama F3.2]
```

### Diagrama F3.2 — Sincronización al recuperar señal (dominio: cliente + servidor)

```mermaid
flowchart TD
    A[Evento window.online<br/>o reintento manual] --> B[Tomar primer Pickup pendiente<br/>de cola IndexedDB]
    B --> C[POST a /api/pickups<br/>con UUID cliente]
    C --> D{Respuesta servidor}
    D -->|200 OK nuevo| E[Servidor crea Pickup<br/>Asigna TRQ<br/>Setea immutable_at<br/>Dispara GenerateTroquelJob]
    D -->|200 OK existente| F[Servidor detecta UUID ya procesado<br/>Devuelve registro existente<br/>Idempotencia natural]
    D -->|409 Conflict GeneratorResponsible| G[Responsible quedó inactive<br/>entre captura y sync]
    D -->|409 Conflict PickupTag| H[Tag ya usado por otro Pickup<br/>sincronizado antes]
    D -->|5xx o timeout| I[Reintento con backoff<br/>exponencial]
    E --> J[Marcar synced: true<br/>en IndexedDB local]
    F --> J
    G --> K[Marcar conflict: true<br/>Notificar al Recolector<br/>Requiere intervención Admin]
    H --> K
    I --> L{Reintentos < 5?}
    L -->|Sí| C
    L -->|No| M[Pausar sync<br/>Notificar al Recolector<br/>Permitir reintento manual]
    J --> N{Más Pickups en cola?}
    N -->|Sí| B
    N -->|No| O[Sync completo]
```

### Happy path en prosa (caso 1: captura offline → sync exitoso)

1. Recolector llega a sucursal, sin señal
2. App detecta ausencia de conectividad y muestra banner "Modo offline"
3. Recolector ejecuta los pasos 1-12 de F2 dentro de la app (GPS, foto, ítems, firma, completar)
4. Toda la captura se guarda en IndexedDB con `synced: false`:
   - UUID del Pickup generado en cliente
   - PickupItems con UUIDs propios
   - Foto guardada como blob en IndexedDB
   - Firma como base64
   - GPS arrival y completion con timestamps reales del momento de captura
5. Pickup queda en estado local `completed` pero **sin código TRQ** (el TRQ no se genera en dispositivo)
6. Recolector continúa con la siguiente parada
7. Al recuperar conectividad, el listener `window.online` dispara `syncPending()`
8. Para cada Pickup pendiente, app envía POST a backend con el UUID del cliente
9. Backend procesa idempotentemente: si el UUID ya existe responde con 200 y registro existente; si es nuevo, lo crea, asigna TRQ, setea `immutable_at` y dispara `PickupCompletedEvent`
10. App marca el Pickup como `synced: true` en IndexedDB local
11. Cuando todos los Pickups pendientes están sincronizados, el banner offline desaparece

### Reglas críticas

- **UUIDs generados en cliente** para Pickup, PickupItem y PickupAttachment (ADR-0007). Esto garantiza idempotencia natural: el servidor responde 200 con el mismo Pickup si recibe el mismo UUID dos veces
- **Timestamps capturados son los del momento real en campo**, no los del momento de sync. Esto es crítico para auditoría: el troquel refleja cuándo pasó la recolección, no cuándo se subió al servidor
- **El código TRQ se asigna en el servidor al sync exitoso**, nunca en el dispositivo (ADR-0007 + Artículo V)
- **`immutable_at` se setea al sync exitoso** con timestamp del servidor — no antes
- **Backend es idempotente por UUID**: mismo Pickup sincronizado dos veces devuelve 200 con el registro existente sin duplicar
- **La cola de pendientes es ilimitada** (ver sección 9 — decisión cerrada con banner de advertencia a las 24h)
- **Sync fallida por error transitorio (5xx, timeout)**: reintento con backoff exponencial 2^n segundos hasta 5 intentos (recomendación inicial — ver sección 9)
- **Sync fallida por conflicto (409)**: no se reintenta automáticamente, requiere intervención humana

### Manejo de conflictos al sincronizar

**Caso 2 — GeneratorResponsible quedó `inactive` entre captura y sync**
- El Admin desactivó al Responsible mientras el Recolector estaba offline
- Backend rechaza el Pickup con 409 Conflict y mensaje específico
- App marca el Pickup como `conflict: true` en IndexedDB y notifica al Recolector con banner
- El Pickup queda en limbo: ya se capturó en campo, pero no se puede emitir troquel
- Resolución: Admin debe revisar el caso. Opciones (a definir con equipo): reactivar al Responsible para validar retroactivamente, o anular el Pickup con compensación al Generador

**Caso 3 — PickupTag ya fue usada por otro Pickup sincronizado antes**
- Otro Recolector (o el mismo en otro dispositivo) ya sincronizó un Pickup con la misma PickupTag mientras este estaba offline
- Backend rechaza con 409 Conflict
- App marca conflicto, notifica al Recolector
- Resolución: requiere Admin para reasignar tag o anular uno de los Pickups

**Caso 4 — Sync parcial con múltiples Pickups en cola**
- Cola tiene N Pickups, algunos sincronizan OK y otros entran en conflicto
- La cola **no se bloquea por un conflicto**: el item con conflicto queda marcado y la cola sigue con el siguiente
- Recolector ve en la app cuántos Pickups quedan en conflicto (badge en el ícono de sync)
- Reintento manual permite intentar de nuevo los que quedaron en conflicto (útil si el Admin resolvió la situación entretanto)

**Caso 5 — Reintento por error transitorio agotado**
- 5 reintentos fallaron por 5xx o timeout
- App pausa el sync automático para ese Pickup y muestra notificación al Recolector
- Recolector puede gatillar reintento manual desde la cola

### Reglas técnicas del cliente offline

- Service Worker con `navigateFallbackAllowlist` limitado a `/^\/recolector/` (Artículo V constitución frontend)
- IndexedDB vía Dexie, stores: `routes`, `pickups_pending`, `pickup_tags`, `generators`, `responsibles`, `residue_types`, `attachments_blobs`
- Foto comprimida en cliente antes de guardar como blob (ver pregunta abierta en sección 9 sobre tamaño)
- Firma como base64 (formato compacto, suficiente para canvas reconstruido)
- GPS capturado vía `navigator.geolocation.getCurrentPosition()` en cada tap relevante, **nunca con watchPosition** (drena batería e iOS lo restringe en PWA)

---

## 6. Flujo F4 — Corrección post-firma

**Actor:** Administrativo con permiso `pickup_correction.create`
**Precondición:** Pickup en estado `completed` con `immutable_at` seteado

### Happy path

1. Admin accede al detalle del Pickup desde el panel de gestión, ve el troquel original y los datos completos
2. Tap "Solicitar corrección"
3. Admin completa: motivo (enum: error de peso, error de tipo de residuo, error de generador, otro), detalle de texto libre, opcionalmente adjunto
4. Sistema crea `PickupCorrection` en estado `pending_approval`, vinculada al Pickup original por `pickup_id`
5. Sistema notifica vía email y dentro de la app a los Admins con permiso `pickup_correction.approve` (excluyendo al solicitante)
6. Segundo Admin recibe notificación, abre la solicitud, ve el detalle y el Pickup original
7. Si **aprueba**:
   - Sistema setea PickupCorrection en `approved` con timestamp y `approved_by_user_id`
   - Sistema renderiza PDF hijo encadenado al original, con su propio SHA-256 y referencia explícita al número TRQ original
   - PDF hijo se sube a S3 con URL firmada
   - Ambos PDFs (original + corrección) se envían por email al GeneratorResponsible que firmó el troquel original
   - Ambos PDFs quedan visibles en el portal del Generador (SANA-9)
8. Si **rechaza**:
   - Sistema setea PickupCorrection en `rejected` con motivo del rechazo y `rejected_by_user_id`
   - Notificación al solicitante con motivo

### Reglas críticas

- **El Pickup original nunca se modifica** — `immutable_at` lo garantiza a nivel de DB y de policy
- **El PDF original queda intacto** y accesible — la corrección es un PDF adicional, no un reemplazo
- **PDF de corrección referencia al troquel original** por número TRQ en su contenido, no es un troquel autónomo
- **Segregación de funciones**: quien crea la PickupCorrection **no puede aprobarla** — debe ser otro Admin. Esto es no negociable para soportar auditoría OPDS
- **La cadena (original + corrección) es auditable**: ambos eventos quedan en `owen-it/laravel-auditing` con timestamps y actores
- **Una PickupCorrection aprobada no puede deshacerse** — si la corrección a su vez es errónea, se requiere otra PickupCorrection encadenada (cadena de correcciones permitida pero auditada)
- Permisos diferenciados: `pickup_correction.create`, `pickup_correction.approve`, `pickup_correction.reject`

### Flujos alternativos

| Caso | Comportamiento |
|---|---|
| **No hay otro Admin con `pickup_correction.approve`** | Sistema notifica al solicitante: "No hay aprobadores disponibles. Contactá al administrador del operador para asignar permisos" — la corrección queda en `pending_approval` indefinidamente hasta que haya aprobador |
| **Solicitante intenta aprobar su propia solicitud** | Backend rechaza con error de policy. La UI ni siquiera muestra el botón |
| **Cadena de correcciones** (corrección de una corrección) | Permitida pero auditada. Cada PDF hijo referencia al inmediato anterior en la cadena |
| **Generador no tiene email registrado al momento de aprobación** | El PDF de corrección queda solo en el portal del Generador y en S3. Notificación al Admin para regularizar el contacto |

---

## 7. Flujo F5 — Generación del troquel PDF (job asíncrono)

**Actor:** sistema (job `GenerateTroquelJob`)
**Trigger:** evento `PickupCompletedEvent` (Pickup pasa a `completed` con `immutable_at` seteado, sea por sync online o por sync offline diferido)

### Happy path

1. `PickupCompletedEvent` se dispara al setear `immutable_at` en el Pickup
2. Listener `GenerateTroquelListener` despacha `GenerateTroquelJob` a la cola (queue driver `database` — sin Redis en MVP)
3. Job toma los datos del Pickup: operador, generador, sucursal, recolector, PickupItems, GPS arrival/completion, timestamps, firma base64, URLs de fotos
4. Job asigna código TRQ vía lock pesimista sobre `pickup_code_sequences`:
   - Lock por `(operator_id, fecha)` para evitar colisiones por sync concurrente
   - Incrementa el correlativo del día para ese operador
   - Genera código `TRQ-{YYMMDD}-{NNNN}` con padding de ceros
5. Job renderiza plantilla Blade a HTML con los datos del Pickup
6. DomPDF convierte HTML a PDF
7. Job calcula SHA-256 sobre el PDF final
8. Job sube el PDF a S3 con URL firmada (expiración a definir — recomendación 7 días, ver SANA-9 para acceso permanente vía portal)
9. Job actualiza el Pickup con `troquel_pdf_url`, `troquel_pdf_hash`, `troquel_code` (TRQ)
10. Job dispara `SendTroquelEmailJob` con el PDF adjunto al GeneratorResponsible que firmó

### Reglas críticas

- **Hash SHA-256 sobre PDF final** permite verificar no-alteración posterior. Si alguien compara el PDF descargado contra el hash en DB, debe coincidir byte a byte
- **Lock pesimista sobre `pickup_code_sequences`** evita colisiones cuando dos Recolectores sincronizan al mismo tiempo Pickups del mismo operador en el mismo día
- **3 reintentos antes de notificar al Admin** — si falla la generación del PDF (DomPDF crash, S3 down, etc.), el job reintenta con backoff. Tras 3 fallas, alerta al Admin del operador
- **PDF + email son canales obligatorios** — no opcionales (Artículo V backend + Artículo 6 constitución global). El PDF también queda en el portal del Generador (canal doble obligatorio, SANA-9)
- **El TRQ se asigna acá, no antes**. Específicamente no se asigna en cliente offline (ADR-0007)
- **Sin AFIP, sin blockchain, sin firma digital con token oficial** (Won't Have). El hash SHA-256 + timestamp del servidor + immutabilidad de DB son la prueba forense del MVP
- Si el job falla y se reintenta, **no se genera un TRQ nuevo** — se reusa el ya asignado al Pickup. Esto requiere que el código TRQ se asigne **antes** del render del PDF, no después

### Flujos alternativos

| Caso | Comportamiento |
|---|---|
| **DomPDF crash** (plantilla rota, datos inválidos) | 3 reintentos. Tras la 3ra falla, alerta al Admin con el `pickup.id` y el error. Pickup queda en `completed` sin troquel emitido |
| **S3 down al subir PDF** | 3 reintentos con backoff. Tras 3 fallas, alerta y se reintenta automáticamente cada 30 minutos hasta éxito o intervención manual |
| **Email falla** (SendGrid down) | `SendTroquelEmailJob` se reintenta independientemente. El PDF ya está en S3 y accesible desde el portal — el email es notificación, no canal exclusivo |
| **Lock pesimista timeout** | Reintento del job. El timeout debe ser corto (~2 segundos) para no bloquear sync concurrentes |

---

## 8. Reglas transversales (consolidadas)

### Offline-first
- **Solo para `/recolector/*`** — el resto del sistema es online-only (Artículo V constitución frontend)
- Service Worker con `navigateFallbackAllowlist` limitado a `/^\/recolector/`
- IndexedDB vía Dexie como única persistencia local

### UUIDs en cliente
- **Solo para entidades offline**: Pickup, PickupItem, PickupAttachment, PickupCorrection (ADR-0007)
- Generación con `crypto.randomUUID()` (disponible nativamente en navegadores modernos)
- El servidor respeta el UUID del cliente; mismo UUID dos veces = 200 con registro existente

### GPS y dispositivo
- **Eventos explícitos solo** (tap), nunca `watchPosition` (drena batería + restricciones iOS)
- Coordenadas en `DECIMAL(10,7)` (WGS84)
- Si el dispositivo deniega permiso de GPS, el Pickup no se puede completar (regla de negocio crítica)

### Timestamps
- **DB en UTC**, renderizados en `operator.default_timezone`
- **Captura usa el reloj real del dispositivo** en el momento del evento (para reflejar realidad operativa)
- **`immutable_at` y código TRQ usan timestamp del servidor** (para evitar manipulación)

### Multi-tenant
- Toda entidad lleva `operator_id` con trait `BelongsToOperator`
- Pickup, PickupItem, PickupCorrection, etc. heredan `operator_id` del Recolector y validan coincidencia con el Generador en el backend

### Inmutabilidad
- **Pickup completado es inmutable** (Artículo V) — toda modificación pasa por PickupCorrection
- **Troquel PDF inmutable** — corrección genera PDF hijo encadenado, original intacto
- **`immutable_at` es el sello técnico** que garantiza esto a nivel DB

### Tests obligatorios

Estos tests son **gating para deploy** según Artículo IV constitución backend:

- Captura offline: encolar → ir online → sync → verificar idempotencia (mismo UUID dos veces no duplica)
- Sync con conflicto GeneratorResponsible inactivo: marca conflicto, no rompe cola
- Sync con conflicto PickupTag usada: marca conflicto, no rompe cola
- Inmutabilidad post-firma: intento de UPDATE directo al Pickup completado rechazado
- Generación de TRQ con lock pesimista: dos jobs concurrentes no asignan el mismo TRQ
- Cadena de PickupCorrection: aprobación de corrección de corrección encadenada correctamente
- Aislamiento multi-tenant: Recolector del operador A no puede ver/escribir Pickups del operador B
- Segregación de funciones: solicitante de PickupCorrection no puede aprobarla
- Permisos por permiso: usuario sin `pickup.create` no puede completar Pickup aunque tenga rol Recolector

### Frontend específico (Artículo VII frontend)

- Composables: `usePickupCapture`, `useOfflineSync`, `useGPS`, `useCamera`, `useSignature`
- Stores Pinia: `routeStore`, `pickupStore`, `syncStore`
- Selectores de test con `data-test="..."`, nunca clases Tailwind
- Permisos vía composable `usePickupPermissions`, nunca evaluación directa en template

---

## 9. Preguntas abiertas y supuestos

### Decisiones cerradas (referencia)

> **DECISIÓN — Cambio de operador activo mid-turno: NO PERMITIDO.**
> Un Recolector inicia turno bajo un operador específico (heredado del login + selección si aplica de SANA-1). Durante el turno, la opción "Cambiar operador" del menú de usuario queda **deshabilitada**. Si el Recolector necesita operar bajo otro operador, debe cerrar el turno actual y reiniciar. El operador activo del turno se persiste en el contexto y en cada Pickup capturado.

> **DECISIÓN — Cola de pendientes offline: ILIMITADA con advertencia a las 24h.**
> La app no impone un tope de Pickups pendientes en IndexedDB. Cuando hay al menos un Pickup con más de 24 horas sin sincronizar, la app muestra **banner permanente de advertencia** en la vista del Recolector: "Tenés N Pickups sin sincronizar desde hace más de 24 horas. Buscá señal o contactá al coordinador". El banner persiste hasta que todos los Pickups antiguos estén sincronizados o resueltos.

### DECISIÓN — criterio conservador MVP

Las decisiones siguientes se tomaron aplicando criterio conservador: menor complejidad, menor superficie de código, menor riesgo. **No requieren confirmación adicional del equipo para arrancar la implementación.**

**1. Política de reintentos para sync offline**
5 reintentos con backoff exponencial: 2, 4, 8, 16 y 32 segundos entre intentos sucesivos. Intervalo máximo entre reintentos: 32 segundos. Si los 5 reintentos consecutivos fallan, el Pickup queda marcado en la cola local como `retry_exhausted` y **no se reintenta automáticamente más**. Requiere acción manual: el Recolector puede tap "Reintentar ahora" desde la vista de Pendientes, o el Admin puede gestionar el caso desde el panel de gestión.

**2. Tamaño y compresión de fotos antes de subir**
El cliente redimensiona la imagen a un máximo de **1280px en el lado más largo** antes de almacenar y subir, con compresión **JPEG al 75% de calidad**. La operación se ejecuta en el dispositivo del Recolector antes del POST al backend para no consumir datos innecesarios en campo. No se valida tamaño mínimo de la imagen en el MVP — se confía en que el Recolector toma una foto razonable.

**3. Rangos de peso "esperables" por tipo de residuo: NO se validan en SANA-4**
El peso se registra tal como lo declara el Recolector, sin warning ni validación de rango. La reconciliación de peso ocurre en **Recepción en planta (SANA-5)** con los umbrales 5%/15% ya definidos en el Artículo V de la constitución backend. Esta decisión simplifica la captura en campo (donde el Recolector no tiene contexto para evaluar "razonabilidad") y concentra la verificación en planta, donde hay balanza calibrada y operario entrenado.

> **Nota:** el flujo F2 de este documento (paso 7 y la fila "Peso declarado fuera de rangos esperables" en alternativos) deben leerse a la luz de esta decisión — en MVP **no hay warning de rango**, el peso se acepta como viene. Estos pasos quedaron escritos como referencia para futura iteración.

**4. Notificación al Recolector cuando hay conflicto de sync**
Banner visible en la app del Recolector al próximo login, con detalle del conflicto y referencia al Pickup en error. El Recolector tiene además un apartado **"Pendientes"** en la app donde puede ver todos sus Pickups en estado `conflict` o `retry_exhausted`. **Sin push notifications en el MVP** — requieren configuración de FCM/APNs que no justifica el alcance del MVP.

**5. Resolución del conflicto "GeneratorResponsible inactivo al sync"**
El Pickup queda en estado `sync_error` con motivo `responsible_inactive` (no se auto-resuelve). El Admin del operador recibe notificación (email + banner en dashboard) y tiene **dos opciones desde el panel de gestión**:

- **Reasignar la firma** a otro GeneratorResponsible habilitado del mismo Generador → genera una `PickupCorrection` automática con motivo `responsible_reassigned` que sigue el flujo F4 de aprobación
- **Cancelar el Pickup** con justificación textual obligatoria → el Pickup pasa a estado `cancelled`, sin troquel emitido, con motivo auditable

El sistema **no toma la decisión legal por su cuenta**. La cadena (Pickup original con firma de Responsible que luego fue desactivado + corrección con nuevo firmante O cancelación con justificación) queda completamente auditable ante OPDS.

### Por confirmar con el equipo

- **Tiempo de expiración de URL firmada de S3 para el troquel emitido**: recomendación 7 días, con acceso permanente vía portal del Generador (SANA-9)
- **Comportamiento del banner offline cuando recupera señal pero queda 1 conflicto**: ¿se mantiene el banner offline visible, se cambia por banner de conflicto, o ambos?

### Fuera de scope del MVP (Won't Have aplicable a SANA-4)

- Tracking GPS continuo del Recolector (solo eventos clave)
- App móvil nativa (es PWA)
- Bluetooth con balanzas para peso automático
- QR bolsa-a-bolsa (trazabilidad individual fina)
- Firma digital con token AFIP o blockchain
- Computer vision para detectar tipo de residuo desde la foto (V2 con agente de Trazabilidad)
- **Validación de rangos de peso en campo** — por decisión 3 de esta sección (la reconciliación vive en SANA-5)
- **Push notifications** — por decisión 4 de esta sección

---

## 10. Dependencias y referencias

### ADRs aplicables
- **ADR-0001** — Stack: Laravel 12 + Vue 3 + MySQL
- **ADR-0002** — Auth: Sanctum cookie-based + Spatie
- **ADR-0003** — Multi-tenant por columna `operator_id`
- **ADR-0004** — Pickup como agregado central
- **ADR-0006** — Offline-first solo Recolector
- **ADR-0007** — UUIDs generados en cliente para entidades offline

### Artículos de constitución
- **Backend Artículo I** — Stack no negociable
- **Backend Artículo II** — Arquitectura interna (FormRequest → Controller → Service → Model)
- **Backend Artículo III** — Entidades offline con UUID en cliente
- **Backend Artículo IV** — Tests NON-NEGOTIABLE
- **Backend Artículo V** — Reglas de negocio críticas (Pickup inmutable, TRQ correlativo, GPS obligatorio, firma de responsible designado)
- **Frontend Artículo I** — Stack
- **Frontend Artículo V** — PWA offline solo Recolector
- **Frontend Artículo VI** — Operador activo / multi-tenant
- **Frontend Artículo VII** — Tests NON-NEGOTIABLE

### Entidades del modelo de datos involucradas
- `pickups` — entidad raíz del agregado (estados, GPS, timestamps, firma, `immutable_at`, `troquel_code`, `troquel_pdf_url`, `troquel_pdf_hash`)
- `pickup_items` — detalle por tipo de residuo (UUID en cliente)
- `pickup_attachments` — fotos en S3 (UUID en cliente)
- `pickup_corrections` — correcciones encadenadas (UUID en cliente)
- `pickup_tags` — QR de talonario (ciclo `issued → assigned → used → lost`)
- `pickup_code_sequences` — correlativo TRQ por operador/día con lock pesimista
- `routes`, `route_template_stops` — ruta del día (SANA-3)
- `generators`, `generator_sucursales`, `generator_responsibles` — destino y firmante (SANA-1)
- `drivers`, `vehicles` — actor y herramienta de recolección (SANA-1)
- `residue_types` — catálogo (read-only)
- `notifications` — email del troquel (canal obligatorio)

### Documentos de referencia
- `CONTEXTO-SESION-GASTON.md` sección 8 — flujos diseñados de SANA-4
- `CONTEXTO-PROYECTO-SANA.md` secciones 5 (ADRs), 6 (modelo de datos), 7 (reglas de negocio críticas)
- `docs/01-disenar/data-model.md` — schema completo
- `docs/01-disenar/moscow.md` — alcance del MVP
- `docs/01-disenar/agentes/mapeo-pickup-lote.md` — mapeo de PickupItem a "Lote" del orquestador V2
- `docs/01-disenar/flujos/sana-1-auth.md` — auth y multi-tenant que SANA-4 da por implementados

---

*Flujo formalizado a partir de `CONTEXTO-SESION-GASTON.md` sección 8. Incluye decisiones cerradas en esta sesión sobre cambio de operador mid-turno (no permitido) y cola offline ilimitada con banner a las 24h, más 5 decisiones cerradas con criterio conservador MVP (sección 9). Quedan dos puntos por confirmar con el equipo (expiración de URL S3, comportamiento de banner combinado) y las 2 decisiones provisionales del Artículo 9 marcadas con ⚠️ antes de pasar a `/speckit-specify`.*
