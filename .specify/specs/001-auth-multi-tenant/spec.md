# Spec — SANA-1: Auth + multi-tenant + CRUDs base

## Metadata

| Campo | Valor |
|---|---|
| **Ticket Jira** | SANA-1 |
| **Nombre de feature** | Auth + multi-tenant + CRUDs base |
| **Estado** | Borrador (pendiente de aprobación de Pablo) |
| **Aprobado por** | _(pendiente — Pablo Passaglia)_ |
| **Sprint objetivo** | Sprint 1 |
| **Crítico para demo Iraola (5 de junio)** | Sí — prerrequisito de todo lo demás |
| **Versión del proyecto** | `sana-gaston` |
| **Documento de flujo origen** | `docs/01-disenar/flujos/sana-1-auth.md` |
| **ADRs aplicables** | ADR-0001, ADR-0002, ADR-0003, ADR-0008 |
| **Constitución backend** | Artículos I, II, V, VI, VII (Git/PRs), IX (SDD) |
| **Constitución frontend** | Artículos I, III, IV, VI, VIII |
| **Decisiones de discovery** | D1–D3 (roles), D-CAA-vencido, D-multi-tenant-columna, D-sanctum-cookie |

---

## 1. Resumen ejecutivo

SANA-1 establece la **base de identidad, autorización y datos maestros** sobre la que se apoyan todas las demás features del MVP. Resuelve tres bloques transversales: (1) cómo se autentica un usuario y cómo el sistema sabe qué operador está usando en cada momento; (2) cómo se garantiza que los datos de un operador nunca se mezclen con los de otro (aislamiento multi-tenant); (3) cómo se gestionan las entidades maestras (Generadores, Choferes, Vehículos, Plantas) que el resto del sistema da por existentes.

Sin SANA-1 funcionando, no se puede capturar un Pickup (SANA-4), planificar una Ruta (SANA-3), recibir en planta (SANA-5) ni emitir un troquel. Es la cimentación.

---

## 2. Dolores que cubre

| Dolor / Riesgo | Cómo SANA-1 contribuye |
|---|---|
| Cuentas compartidas y sin trazabilidad de quién hizo qué | Cada acción regulatoria queda atada a un usuario identificado |
| Información de un operador filtrándose a otro | Aislamiento multi-tenant obligatorio por columna `operator_id` |
| Generadores sin datos consistentes (CUIT mal cargado, sin responsables habilitados) | Validación con dígito verificador, ciclo de estados, requisito de GeneratorResponsible |
| CAA, licencias, seguros y VTV venciendo sin aviso | Captura estructurada de vencimientos con alertas (implementación de alertas en feature dedicada, captura en SANA-1) |
| Errores en asignación de permisos que habilitan a operar fuera de scope | Permisos por permiso, no por rol — granularidad fina en autorización |

Los 8 dolores documentados (D1–D8) están más directamente cubiertos por SANA-4, SANA-5 y SANA-7. SANA-1 es infraestructural y los habilita a todos.

---

## 3. Historias de usuario

Cada historia está **etiquetada con prioridad** según necesidad para el demo del 5 de junio:

- **P1 (alta)** — crítica para demo. Roles Recolector y Administrativo. Implementación en Sprint 1.
- **P2 (media)** — necesaria para MVP completo pero no para demo. Operador.
- **P3 (baja)** — completar MVP. Roles Gerencia y Generador.

---

### 3.1 Historias del Administrativo (P1 — alta)

#### H-ADMIN-01 — Login del Administrativo
**Como** Administrativo del operador
**Quiero** autenticarme con email y contraseña
**Para** acceder al panel de gestión y operar dentro del operador correspondiente

**Criterios de aceptación:**
- **Dado** que existo en el sistema con cuenta activada y pertenezco al menos a un operador, **Cuando** ingreso credenciales correctas, **Entonces** el sistema establece sesión y me redirige al panel administrativo del operador
- **Dado** que pertenezco a múltiples operadores, **Cuando** completo login, **Entonces** el sistema me presenta pantalla de selección de operador antes de redirigir
- **Dado** credenciales inválidas, **Cuando** intento ingresar, **Entonces** veo mensaje genérico sin distinguir si falló email o contraseña
- **Dado** 5 intentos fallidos consecutivos, **Cuando** intento el sexto, **Entonces** la cuenta queda bloqueada por 15 minutos
- **Dado** que el CAA del operador está vencido, **Cuando** logueo, **Entonces** ingreso correctamente pero veo banner persistente indicando el bloqueo de operaciones principales

#### H-ADMIN-02 — Crear usuario nuevo
**Como** Administrativo con permiso `user.create`
**Quiero** dar de alta un usuario en el sistema
**Para** habilitar nuevos miembros del equipo (Recolectores, otros Admin, Operadores, Gerencia)

**Criterios de aceptación:**
- **Dado** que completo el formulario con nombre, email, rol y operadores válidos, **Cuando** confirmo, **Entonces** el usuario se crea y recibe email de activación con link válido por 48 horas
- **Dado** que el email ya existe en el sistema, **Cuando** envío el formulario, **Entonces** el sistema me ofrece vincular el usuario existente a este operador en lugar de crear duplicado
- **Dado** que intento asignar un rol que no tengo permiso de asignar, **Cuando** envío el formulario, **Entonces** el sistema rechaza la operación con error de permiso
- **Dado** que intento crear usuario en un operador al que yo no pertenezco, **Cuando** envío el formulario, **Entonces** el sistema rechaza la operación
- **Dado** que el link de activación expira, **Cuando** el usuario destinatario lo abre, **Entonces** ve opción de solicitar reenvío
- La contraseña temporal nunca se muestra en pantalla — solo se envía por email al destinatario

#### H-ADMIN-03 — Listar y filtrar usuarios del operador
**Como** Administrativo
**Quiero** ver la lista de usuarios pertenecientes a mi operador activo
**Para** auditar quiénes tienen acceso y en qué rol

**Criterios de aceptación:**
- **Dado** que accedo al módulo de usuarios, **Cuando** la pantalla carga, **Entonces** veo solo los usuarios que pertenecen al operador activo
- El listado permite filtrar por rol y por estado de cuenta (activo, no activado, suspendido)
- El listado nunca incluye usuarios de otros operadores, ni siquiera por error de query

#### H-ADMIN-04 — Suspender o reactivar usuario
**Como** Administrativo con permiso `user.suspend`
**Quiero** suspender un usuario del operador sin eliminarlo
**Para** revocar acceso temporal sin perder histórico

**Criterios de aceptación:**
- **Dado** un usuario activo, **Cuando** lo suspendo, **Entonces** sus sesiones activas se invalidan y no puede volver a loguearse hasta reactivación
- La suspensión es reversible — el usuario puede ser reactivado por otro Admin
- La acción queda en log de auditoría con timestamp y actor

#### H-ADMIN-05 — Crear Generador
**Como** Administrativo
**Quiero** dar de alta un Generador en mi operador
**Para** comenzar la relación comercial y poder asignarlo a futuras rutas

**Criterios de aceptación:**
- **Dado** que completo CUIT, razón social, categoría y datos de CAA, **Cuando** confirmo, **Entonces** el Generador se crea en estado `prospect` asociado al operador activo
- **Dado** un CUIT con dígito verificador inválido, **Cuando** envío el formulario, **Entonces** el sistema rechaza con error de validación específico
- **Dado** un CUIT que ya existe en el sistema (cualquier operador), **Cuando** intento crearlo, **Entonces** el sistema indica que el CUIT ya está registrado
- El Generador recién creado no puede ser asignado a Pickups hasta tener al menos un GeneratorResponsible y CAA vigente

#### H-ADMIN-06 — Activar Generador desde `prospect`
**Como** Administrativo
**Quiero** transicionar un Generador de `prospect` a `active`
**Para** habilitarlo para operaciones

**Criterios de aceptación:**
- **Dado** un Generador en `prospect` con al menos un GeneratorResponsible designado y CAA vigente, **Cuando** lo activo, **Entonces** queda disponible para asignación a rutas
- **Dado** un Generador sin GeneratorResponsibles, **Cuando** intento activarlo, **Entonces** el sistema lo rechaza con mensaje específico
- **Dado** un Generador con CAA vencido, **Cuando** intento activarlo, **Entonces** el sistema lo rechaza con mensaje específico

#### H-ADMIN-07 — Gestionar GeneratorResponsibles
**Como** Administrativo
**Quiero** agregar y mantener la lista de personas autorizadas a firmar troqueles por cada Generador
**Para** que el Recolector pueda obtener firma válida en campo

**Criterios de aceptación:**
- Puedo agregar, editar y desactivar GeneratorResponsibles de un Generador del operador activo
- Cada Responsible requiere nombre completo, DNI y un estado (`active`/`inactive`)
- Solo los `active` aparecen como opciones disponibles para firmar troqueles (regla usada en SANA-4)
- Desactivar un Responsible no invalida troqueles ya firmados por él

#### H-ADMIN-08 — Crear y mantener Chofer
**Como** Administrativo
**Quiero** dar de alta un Chofer en el sistema
**Para** asignarlo a rutas de recolección

**Criterios de aceptación:**
- El alta de Chofer requiere nombre, número de licencia y fecha de vencimiento
- El alta crea o vincula a un usuario con rol Recolector (1:1 dentro del operador activo; un mismo usuario puede ser Chofer en N operadores)
- El sistema captura fecha de capacitación en materiales peligrosos y días libres declarados
- Un Chofer con licencia vencida no puede ser asignado a rutas (validación se ejecuta en SANA-3, dato se captura acá)
- La baja del Chofer requiere que no tenga rutas activas asignadas

#### H-ADMIN-09 — Crear y mantener Vehículo
**Como** Administrativo
**Quiero** registrar los vehículos disponibles para recolección
**Para** que el sistema pueda validar capacidad y compatibilidad de carga

**Criterios de aceptación:**
- El alta requiere patente única, capacidad en kg, tipos de residuo permitidos y datos de CAA, seguro y VTV con sus vencimientos
- La patente debe seguir formato argentino válido
- Los tipos de residuo permitidos se vinculan al catálogo de `residue_types` (relación n:m)
- Un Vehículo con cualquier vencimiento expirado (CAA, seguro o VTV) no puede ser asignado a rutas (validación en SANA-3)
- Los vencimientos se capturan acá para que las alertas correspondientes los consuman

#### H-ADMIN-10 — Crear y mantener Planta de tratamiento
**Como** Administrativo
**Quiero** registrar las plantas de tratamiento del operador
**Para** asignar destinos a las rutas y permitir flujos de recepción

**Criterios de aceptación:**
- El alta requiere nombre, dirección, coordenadas GPS (con precisión de 7 decimales) y tipos de residuo que la planta puede tratar
- Un operador puede tener múltiples plantas
- La baja de una planta requiere verificación de que no tenga recepciones activas asignadas

#### H-ADMIN-11 — Solicitar cambio de password propio
**Como** Administrativo autenticado
**Quiero** cambiar mi propia contraseña
**Para** mantener la seguridad de mi cuenta

**Criterios de aceptación:**
- El cambio requiere contraseña actual + nueva + confirmación
- La nueva contraseña debe cumplir política (mínimo 8 caracteres, sin requisitos adicionales de complejidad)
- Al cambiar exitosamente, todas las demás sesiones activas del usuario se invalidan
- La nueva contraseña no puede ser igual a la actual

---

### 3.2 Historias del Recolector (P1 — alta)

#### H-RECOL-01 — Login del Recolector
**Como** Recolector
**Quiero** autenticarme en la app móvil con email y contraseña
**Para** acceder a mis rutas asignadas

**Criterios de aceptación:**
- Uso el mismo flujo de login que el resto de los roles (decisión provisional confirmada con ⚠️ en sección 9)
- Tras login exitoso, el sistema me redirige automáticamente a la vista del Recolector
- Si pertenezco a un solo operador, no veo pantalla de selección
- El login en la PWA establece sesión persistente vía cookie HttpOnly que sobrevive al cierre del navegador (necesario para operar offline)

#### H-RECOL-02 — Cambio de contraseña en la app
**Como** Recolector autenticado
**Quiero** poder cambiar mi contraseña desde la app
**Para** seguir las políticas de seguridad sin depender del Admin

**Criterios de aceptación:**
- El cambio sigue el mismo flujo y reglas que cualquier usuario autenticado (ver H-ADMIN-11)
- La operación requiere conectividad — no puede hacerse offline

#### H-RECOL-03 — Recuperación de contraseña
**Como** Recolector que olvidó su contraseña
**Quiero** restablecer mi contraseña desde la app
**Para** poder volver a operar sin depender del Admin

**Criterios de aceptación:**
- Solicito recuperación desde pantalla de login con mi email
- El sistema responde siempre con el mismo mensaje, exista o no el email registrado
- Si el email existe, recibo link válido por 60 minutos, de un solo uso
- Puedo solicitar hasta 3 recuperaciones por hora; solicitudes adicionales se ignoran sin notificación
- Al completar el restablecimiento, todas mis sesiones activas se invalidan

#### H-RECOL-04 — Acceso restringido a vista del Recolector
**Como** sistema
**Quiero** que el Recolector solo acceda a la vista `/recolector`
**Para** evitar exposición accidental de datos administrativos o de otros roles

**Criterios de aceptación:**
- Un usuario con rol Recolector que intenta acceder a una ruta administrativa recibe error de autorización
- La vista del Recolector no muestra acceso al panel administrativo en la UI
- Los permisos del Recolector están limitados a `route.view_own`, `pickup.create`, `pickup.complete` y permisos de visualización de catálogos (asignados vía rol en seed)

---

### 3.3 Historias del Operador (P2 — media)

#### H-OPER-01 — Login del Operador
**Como** Operador de planta
**Quiero** autenticarme y acceder a la vista de recepción
**Para** procesar las recolecciones que llegan a mi planta

**Criterios de aceptación:**
- Tras login, soy redirigido a `/planta`
- Si pertenezco a múltiples operadores, veo pantalla de selección
- Mi rol me permite gestionar recepciones (regla aplicada en SANA-5)
- En SANA-1 solo se valida que el rol exista y los permisos correspondientes estén asignados; los CRUDs de recepción se cubren en SANA-5

#### H-OPER-02 — Permisos de planta correctamente asignados
**Como** sistema
**Quiero** que el rol Operador tenga los permisos correctos para SANA-5 cuando se implemente
**Para** que no haya bloqueos al avanzar a la siguiente feature

**Criterios de aceptación:**
- La seed inicial de roles incluye al rol Operador con permisos `reception.create` y `reception.reconcile`
- Estos permisos están definidos en seed pero no se ejercen hasta SANA-5

---

### 3.4 Historias del usuario autenticado (transversales) (P1 — alta para multi-operador)

#### H-USER-01 — Selección de operador post-login
**Como** usuario que pertenece a múltiples operadores
**Quiero** elegir bajo qué operador voy a trabajar
**Para** operar en el contexto correcto

**Criterios de aceptación:**
- **Dado** que pertenezco a 2 o más operadores, **Cuando** completo login, **Entonces** veo pantalla de selección antes de la redirección
- **Dado** que pertenezco a un solo operador, **Cuando** completo login, **Entonces** el operador queda fijado automáticamente sin pantalla de selección

#### H-USER-02 — Cambio de operador activo en caliente
**Como** usuario autenticado que pertenece a múltiples operadores
**Quiero** cambiar el operador activo desde el menú de usuario
**Para** trabajar bajo otro operador sin cerrar sesión

**Criterios de aceptación:**
- La opción "Cambiar operador" aparece en el menú solo si el usuario pertenece a más de un operador
- Al cambiar, el sistema recarga permisos correspondientes al nuevo par (usuario, operador)
- El frontend invalida cachés en memoria asociados al operador anterior
- Si mi rol en el nuevo operador difiere, soy redirigido al landing del nuevo rol
- **Restricción**: el cambio de operador NO está disponible durante un turno activo del Recolector (decisión cerrada de SANA-4)

#### H-USER-03 — Cierre de sesión
**Como** usuario autenticado
**Quiero** cerrar sesión manualmente
**Para** finalizar mi trabajo y proteger mi cuenta

**Criterios de aceptación:**
- El logout invalida la sesión actual
- Tras logout, intentar acceder a cualquier ruta protegida redirige a login
- El logout NO invalida sesiones activas en otros dispositivos (eso solo ocurre al cambiar contraseña)

#### H-USER-04 — Pérdida de acceso al operador activo
**Como** sistema
**Quiero** detectar cuando un usuario pierde acceso al operador que tiene activo en sesión
**Para** forzar logout y evitar acceso indebido

**Criterios de aceptación:**
- **Dado** que un Admin quita al usuario del operador mientras el usuario tiene sesión activa, **Cuando** el usuario hace cualquier request al sistema, **Entonces** el sistema detecta inconsistencia, fuerza logout y muestra mensaje informativo

---

### 3.5 Historias de Gerencia (P3 — baja)

#### H-GER-01 — Login y acceso al panel ejecutivo
**Como** miembro de Gerencia
**Quiero** autenticarme y acceder al panel ejecutivo
**Para** ver KPIs y reportes del operador (cuyo contenido se cubre en features posteriores)

**Criterios de aceptación:**
- Tras login, soy redirigido a `/gerencia`
- Mi rol incluye permisos `dashboard.view` y `report.view_all` definidos en seed
- En SANA-1 solo se valida que el login y los permisos estén correctos; la pantalla de KPIs se cubre en features de reporting

---

### 3.6 Historias del Generador (P3 — baja)

#### H-GEN-01 — Login y acceso al portal del Generador
**Como** Generador
**Quiero** autenticarme y acceder a mi portal
**Para** consultar mis troqueles y reportes (cuyo contenido se cubre en SANA-9)

**Criterios de aceptación:**
- Tras login, soy redirigido a `/portal`
- Mi rol incluye permisos `troquel.view` y `report.view` limitados a mis propios datos
- En SANA-1 solo se valida login y permisos; el contenido del portal se cubre en SANA-9
- El alta de usuarios Generador la hace el Admin igual que cualquier otro rol — no hay self-registration

---

## 4. Reglas de negocio numeradas

Estas reglas son **invariantes del sistema** referenciadas por las historias de arriba. Cada una tiene un ID que se puede invocar desde tasks de tests.

### Identidad y sesión

- **REGLA-001** — Las contraseñas se almacenan con hash criptográficamente seguro, nunca en texto plano ni con hash reversible
- **REGLA-002** — La sesión de un usuario autenticado se materializa en cookie HttpOnly, jamás en almacenamiento accesible por JavaScript del cliente
- **REGLA-003** — Toda contraseña debe tener mínimo 8 caracteres. No hay otras restricciones de complejidad ni expiración periódica ni historial. Esta política está pendiente de revisión con especialista regulatorio antes de implementar (ver decisiones cerradas sección 9 del flujo)
- **REGLA-004** — Cinco intentos fallidos de login consecutivos bloquean la cuenta por 15 minutos
- **REGLA-005** — El mensaje al usuario en login fallido nunca distingue si falló email o contraseña — siempre es genérico
- **REGLA-006** — El mensaje al usuario en recuperación de contraseña nunca confirma si el email existe en el sistema — siempre es el mismo, exista o no
- **REGLA-007** — El link de recuperación de contraseña expira en 60 minutos y es de un solo uso
- **REGLA-008** — El link de activación de cuenta nueva expira en 48 horas y es de un solo uso (renovable bajo demanda)
- **REGLA-009** — Cambiar la contraseña invalida todas las sesiones activas del usuario excepto la actual
- **REGLA-010** — El restablecimiento de contraseña vía recuperación invalida todas las sesiones activas sin excepción
- **REGLA-011** — Máximo 3 solicitudes de recuperación de contraseña por hora por dirección de email; solicitudes adicionales se ignoran silenciosamente sin notificar al usuario
- **REGLA-012** — Una nueva contraseña no puede ser igual a la actual (validación en cambio autenticado)

### Multi-tenant y operador activo

- **REGLA-013** — Toda entidad de dominio del sistema (usuarios en su pertenencia, generadores, choferes, vehículos, plantas, etc.) está asociada a un operador específico mediante el campo `operator_id`
- **REGLA-014** — Ningún listado, búsqueda, lectura ni escritura puede acceder a entidades de un operador al que el usuario activo no pertenece — sin excepciones
- **REGLA-015** — El operador activo del usuario se propaga en cada request del cliente al servidor mediante un header específico, y el servidor valida pertenencia antes de procesar
- **REGLA-016** — Un usuario puede pertenecer a múltiples operadores con roles potencialmente distintos en cada uno
- **REGLA-017** — Cambiar el operador activo en sesión recarga los permisos correspondientes al nuevo par (usuario, operador) y limpia caché de datos del operador anterior
- **REGLA-018** — El cambio de operador activo no está disponible durante un turno activo del Recolector (regla cruzada con SANA-4)

### Autorización

- **REGLA-019** — La autorización se evalúa siempre por permiso específico (ej: `pickup.create`), nunca por nombre de rol
- **REGLA-020** — Los nombres de rol son etiquetas de presentación; la fuente de verdad de autorización son los permisos asignados al par (usuario, operador)
- **REGLA-021** — Los roles del sistema son fijos: Generador, Recolector, Operador, Administrativo, Gerencia. No existe funcionalidad para crear roles personalizados
- **REGLA-022** — No existe UI para asignar permisos individuales; el Admin asigna roles y los permisos vienen predefinidos por rol en seed
- **REGLA-023** — No existe self-registration de usuarios — todos los usuarios son creados por un Administrativo
- **REGLA-024** — Un usuario autenticado solo puede modificar su propia contraseña; nombre, email, rol y operadores los gestiona el Admin
- **REGLA-025** — Un Admin solo puede crear usuarios en operadores a los que él mismo pertenece
- **REGLA-026** — Un Admin solo puede asignar roles que tiene permiso de asignar (no necesariamente puede crear otros Admin)
- **REGLA-027** — Si un email ya existe en el sistema y un Admin intenta crear un usuario con ese email, el sistema ofrece vincular el usuario existente al operador en lugar de crear duplicado

### Auditoría

- **REGLA-028** — Toda operación de login, logout, cambio de contraseña, recuperación de contraseña y bloqueo por intentos fallidos queda registrada en log de auditoría con timestamp, usuario actor y resultado
- **REGLA-029** — Toda creación, modificación y baja de entidad maestra (Usuario, Generador, GeneratorSucursal, GeneratorResponsible, Chofer, Vehículo, Planta) queda en log de auditoría
- **REGLA-030** — Todo cambio de operador activo queda en log de auditoría

### CRUDs y datos maestros

- **REGLA-031** — Las bajas son siempre lógicas (soft delete) — nunca se elimina físicamente registros de entidades de dominio
- **REGLA-032** — Antes de aplicar baja lógica a una entidad, el sistema verifica que no tenga registros asociados activos críticos
- **REGLA-033** — Los listados de entidades aplican aislamiento multi-tenant automáticamente — no se requiere filtrado manual en cada query
- **REGLA-034** — El CUIT de un Generador debe validarse con dígito verificador antes de aceptar el alta
- **REGLA-035** — Un Generador se crea siempre en estado `prospect` y requiere al menos un GeneratorResponsible designado + CAA vigente para pasar a `active`
- **REGLA-036** — Solo GeneratorResponsibles en estado `active` aparecen como opciones para firmar troqueles (consumido por SANA-4)
- **REGLA-037** — Un Chofer está vinculado a un usuario con rol Recolector. Un mismo usuario puede ser Chofer en N operadores; dentro de cada operador la relación user↔driver es 1:1. Ver ADR-0014.
- **REGLA-038** — Un Chofer con licencia vencida no puede ser asignado a Rutas — la validación se ejecuta en SANA-3, el dato del vencimiento se captura acá
- **REGLA-039** — Un Vehículo con CAA, seguro o VTV vencidos no puede ser asignado a Rutas — la validación se ejecuta en SANA-3, los datos se capturan acá
- **REGLA-040** — Las coordenadas GPS de cualquier entidad (Generador.sucursal, Planta) se almacenan con precisión de 7 decimales (WGS84)
- **REGLA-041** — Los vencimientos (CAA, licencia, seguro, VTV) son datos estructurados con fecha y deben alertarse 30 días antes de su vencimiento (la implementación de la alerta vive en feature de alertas; el dato se captura en SANA-1)

### Entidades sensibles a CAA

- **REGLA-042** — El CAA vencido del operador no bloquea login pero sí bloquea operaciones principales (creación de Pickup, asignación de Route, generación de troquel). Un banner persistente informa al usuario tras login

---

## 5. Criterios de aceptación globales

Estos son los tests que la feature completa debe pasar, además de los criterios por historia:

- **CA-G-01** — Un usuario del operador A jamás puede ver, leer ni modificar entidades del operador B mediante ningún endpoint, query o búsqueda
- **CA-G-02** — Un usuario sin el permiso requerido para una acción recibe error 403 (autorización), nunca 404 (no encontrado), incluso si la entidad existe y pertenece a su operador
- **CA-G-03** — Cualquier endpoint que modifica estado del sistema requiere autenticación válida y permiso específico
- **CA-G-04** — Tras un cambio de contraseña vía F3a (recuperación) o F3b (cambio autenticado), un intento de uso de cookie de sesión antigua resulta en error de autenticación
- **CA-G-05** — Tras suspender un usuario, sus sesiones activas se invalidan en el primer request subsiguiente
- **CA-G-06** — La creación de una entidad maestra siempre persiste el `operator_id` automáticamente — nunca requiere que el código de aplicación lo provea explícitamente
- **CA-G-07** — Las consultas de listado de entidades maestras pasan por filtrado multi-tenant automático — nunca devuelven registros de otros operadores
- **CA-G-08** — Bajo carga concurrente (alta de usuarios paralela por distintos Admin), no se generan duplicados de email a nivel sistema
- **CA-G-09** — La seed inicial popula los 5 roles del sistema y todos los permisos referenciados por las historias en una única ejecución idempotente

---

## 6. Edge cases y flujos alternativos

Resumidos del flujo `sana-1-auth.md` y consolidados acá:

| Caso | Comportamiento esperado |
|---|---|
| Login con credenciales correctas pero cuenta suspendida | Mensaje genérico igual que credenciales incorrectas — no revela el estado |
| Login con cuenta no activada (creada pero sin password definida) | Mensaje específico "Tu cuenta todavía no fue activada. Revisá tu email." con opción de reenvío de link |
| Usuario sin operadores asignados al hacer login | Login OK pero pantalla informativa: "Tu cuenta no tiene operadores asignados. Contactá al administrador." Sin acceso al resto del sistema |
| CAA del operador vencido al hacer login | Login OK con banner permanente; operaciones principales bloqueadas a nivel de permiso/policy |
| Link de activación expirado | Pantalla con opción de "Reenviar link de activación" — invalida el link anterior y genera uno nuevo |
| Link de recuperación expirado o ya usado | Pantalla "Este link expiró o ya fue utilizado. Solicitá uno nuevo desde 'Olvidé mi contraseña'" — no distingue entre expirado y usado |
| Múltiples solicitudes de recuperación en corto plazo (más de 3 por hora) | Las solicitudes adicionales se ignoran sin notificación al usuario |
| Intento de baja de Generador con Pickups recientes | El sistema rechaza la operación y ofrece la alternativa de suspender en lugar de eliminar |
| Intento de baja de Chofer con Rutas activas | El sistema rechaza la operación |
| Solicitud de Admin de crear usuario para un operador al que él no pertenece | Error de autorización |
| Cambio de operador activo durante turno del Recolector | Opción deshabilitada en la UI — regla cruzada con SANA-4 |
| Admin quita acceso al operador mientras el usuario tiene sesión activa | En el próximo request, el sistema detecta inconsistencia y fuerza logout |

---

## 7. Fuera de scope

Esta feature **NO incluye** y los siguientes elementos se mantienen como Won't Have del MVP o se difieren a otras features:

- 2FA / MFA
- SSO con proveedores externos (Google, Microsoft, etc.)
- Self-registration de usuarios
- Roles dinámicos creados por el Admin
- UI de asignación de permisos granulares
- Self-service de actualización de nombre / email / rol del propio usuario
- Implementación de las alertas de vencimiento de CAA, licencia, seguro y VTV (la captura del dato vive acá, las alertas en feature dedicada)
- Validaciones cruzadas que pertenecen a SANA-3 (compatibilidad de Vehículo con tipos de residuo de Route, Chofer con licencia vigente al armar Route, etc.)
- Vista de KPIs de Gerencia (SANA-7 / SANA-8)
- Contenido del portal del Generador (SANA-9)
- SIMEL, AFIP, RAG, computer vision, VRP, app nativa, blockchain (Won't Have global del MVP)

---

## 8. Dependencias

### Antes de implementar SANA-1
- Aplicación Laravel inicializada con la estructura definida en `CLAUDE.md` del repo backend
- Aplicación Vue 3 + TypeScript inicializada con la estructura por features
- Estructura `.specify/` configurada con extensión git y hooks
- Configuración de almacenamiento de archivos (no se ejerce en SANA-1 pero queda lista para SANA-4)
- Configuración de mail para envío de links de activación y recuperación

### SANA-1 habilita
- SANA-2 (entidades core adicionales, si se separan en feature distinta)
- SANA-3 (planificación de rutas — consume Choferes, Vehículos, Generadores)
- SANA-4 (PWA Recolector — consume todo lo de SANA-1)
- SANA-5 (Recepción — consume Plantas)
- SANA-6, SANA-7, SANA-8, SANA-9 — todos consumen Auth + multi-tenant

---

## 9. Decisiones provisionales y de criterio conservador

### Decisiones provisionales (pendientes de confirmación con el equipo)

> ⚠️ **PENDIENTE DE CONFIRMACIÓN — Respuestas provisionales de Auth**
>
> Las siguientes tres decisiones se adoptaron como provisionales para no bloquear el diseño. Están incorporadas en esta spec pero requieren confirmación con el equipo y/o Pablo antes de implementar. Si el equipo decide distinto, partes de las historias H-RECOL-01, H-ADMIN-02 y H-USER-01/H-USER-02 requieren ajuste.
>
> Ver `CONTEXTO-SESION-GASTON.md` sección 6.
>
> | # | Pregunta | Respuesta provisional adoptada |
> |---|---|---|
> | 1 | ¿Login del Recolector es igual o separado del resto? | Login único con redirección por rol |
> | 2 | ¿Quién crea usuarios? | Solo el Admin, sin self-registration |
> | 3 | ¿Usuario puede pertenecer a N operadores? | Sí, multi-operador habilitado |

### Decisiones cerradas con criterio conservador MVP

Las siguientes se tomaron aplicando criterio de menor complejidad y menor superficie. No requieren confirmación adicional para arrancar implementación:

- **Política de password** (REGLA-003): mínimo 8 caracteres, sin más requisitos. **Nota previa a implementación**: revisar con especialista regulatorio si normativa de salud aplicable (OPDS, Ley 24.051) exige requisitos específicos
- **Bloqueo por intentos** (REGLA-004): 5 intentos / 15 minutos
- **Rate limit de recuperación** (REGLA-011): 3 solicitudes por hora por email, silencioso
- **Permisos** (REGLA-022): solo roles preestablecidos, sin UI granular
- **Roles** (REGLA-021): fijos en seed, sin custom
- **Self-service de perfil** (REGLA-024): solo cambio de contraseña

### Preguntas bloqueantes del Artículo 9 (no se resuelven en esta spec)

Las tres preguntas bloqueantes del proyecto siguen abiertas y **son del sponsor**:
- P1 — alcance acordado del primer entregable y fecha
- P2 — identidad del cliente firmante
- P3 — destino del MVP (Iraola, Posadas o ambos)

Esta spec puede implementarse sin esperar a P1/P2/P3 porque SANA-1 es prerrequisito de cualquier escenario.

---

## 10. Reglas de constitución aplicables

### Backend
- **Artículo I** — Stack no negociable (Laravel 12, MySQL, Sanctum, Spatie)
- **Artículo II** — Arquitectura interna (FormRequest → Controller → Service → Model → Resource)
- **Artículo V** — Reglas de negocio críticas (incluye CAA vencido como bloqueante)
- **Artículo VI** — Convenciones (permisos por permiso, código en inglés, mensajes en español rioplatense)
- **Artículo VII** — Git y PRs (feature branches, commits con ID de tarea)
- **Artículo IX** — Flujo SDD con spec-kit

### Frontend
- **Artículo I** — Stack (Vue 3 + TS + Vite + Pinia + Tailwind)
- **Artículo III** — Auth Sanctum cookie-based (nunca tokens en localStorage)
- **Artículo IV** — Permisos siempre vía composable
- **Artículo VI** — Operador activo / multi-tenant
- **Artículo VIII** — Convenciones (selectores de test con `data-test`, no clases Tailwind)

---

## 11. Notas para `/speckit-plan`

Cuando esta spec pase a `/speckit-plan`, el plan técnico debe abordar:

- Migraciones para `users`, `operators`, `operator_user`, `generators`, `generator_sucursales`, `generator_responsibles`, `drivers`, `vehicles`, `vehicle_residue_type`, `plants`, `residue_types`, más tablas de Spatie
- Seeds para los 5 roles del sistema con sus permisos predefinidos
- Endpoints REST para login, logout, recovery, activación, CRUDs y selección de operador
- Componentes Vue: páginas de login, recuperación, activación, dashboard administrativo, vista de Recolector mínima (solo landing por ahora — el flujo de captura vive en SANA-4), pantalla de selección de operador, formularios de CRUDs
- Composables: `useAuth`, `useOperator`, `usePermissions`, y composables de permisos por feature (`useUserPermissions`, `useGeneratorPermissions`, etc.)
- Stores Pinia: `authStore`, `operatorStore`
- Tests: tests de aislamiento multi-tenant, tests de permisos por permiso, tests de happy path y edge cases de auth, tests de validación de CUIT
- Plan de seed inicial idempotente

---

*Spec generada a partir de `docs/01-disenar/flujos/sana-1-auth.md` y de las decisiones cerradas en la sesión. Pendiente de aprobación de Pablo antes de pasar a `/speckit-plan` (decisión provisional de Auth) y de confirmación con especialista regulatorio sobre política de password.*
