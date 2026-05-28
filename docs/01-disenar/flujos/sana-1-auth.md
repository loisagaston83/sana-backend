# SANA-1 — Auth + multi-tenant + CRUDs base

| Campo | Valor |
|---|---|
| **Ticket Jira** | SANA-1 |
| **Estado** | Diseño (pendiente de confirmación de preguntas bloqueantes P1/P2/P3 y de respuestas provisionales de Auth) |
| **Fase DDE** | Diseñar |
| **Versión del proyecto** | `sana-gaston` |
| **ADRs aplicables** | ADR-0001 (stack), ADR-0002 (Sanctum + Spatie), ADR-0003 (multi-tenant por columna), ADR-0008 (modelo de desarrollo) |
| **Constitución backend** | Artículos I, II, V, VI |
| **Constitución frontend** | Artículos I, III, IV, VI |
| **Documento de contexto** | `CONTEXTO-SESION-GASTON.md` secciones 6 y 7 |

---

## 1. Contexto y alcance

SANA-1 es la primera feature del MoSCoW y prerrequisito de todas las demás. Cubre los tres bloques transversales que el resto del sistema da por sentados:

- **Autenticación y autorización** de los 5 roles del sistema
- **Multi-tenant** por columna `operator_id` con resolución del operador activo en cada request
- **CRUDs base** de las entidades maestras necesarias para operar: Generadores, Choferes, Vehículos, Plantas

### Qué NO cubre esta feature

- La captura de Pickup, troquel digital y PWA offline → **SANA-4**
- La planificación de rutas (`RouteTemplate`, `Route`, `PickupRequest`) → **SANA-3**
- La gestión de `GeneratorResponsible` como entidad operativa de firma → se cubre acá a nivel CRUD pero el flujo de firma vive en SANA-4
- La recepción en planta → **SANA-5**

### Decisiones provisionales (requieren confirmación con el equipo)

> ⚠️ **PENDIENTE DE CONFIRMACIÓN — Respuestas provisionales de Auth**
>
> Las tres decisiones siguientes se adoptaron en sesión para no bloquear el diseño, pero **deben confirmarse con el equipo antes de codear**. Si el equipo decide distinto, los flujos F1, F2 y F5 requieren ajustes menores. Ver `CONTEXTO-SESION-GASTON.md` sección 6.
>
> | Pregunta | Respuesta provisional | Justificación |
> |---|---|---|
> | ¿Login del Recolector es igual o separado del resto? | **Login único, redirección por rol** | Menos código duplicado, una sola superficie de auth para mantener |
> | ¿Quién crea usuarios? | **Solo el Admin (sin self-registration)** | Más seguro para un MVP regulatorio |
> | ¿Un usuario puede pertenecer a N operadores? | **Sí, multi-operador habilitado** | El modelo de datos ya tiene el pivot `operator_user` |

Independiente de esta feature pero relevante para fijar fecha de implementación: las tres preguntas bloqueantes del Artículo 9 (P1 alcance/fecha, P2 cliente firmante, P3 Iraola/Posadas/ambos) siguen abiertas y son de Pablo.

---

## 2. Roles y permisos del sistema

Los 5 roles del sistema y su superficie post-login:

| Rol | Superficie principal | Permisos típicos (referencia, no exhaustivo) |
|---|---|---|
| **Generador** | Portal del Generador (read-only de sus propios datos, descarga de troqueles y reportes) | `troquel.view`, `report.view` |
| **Recolector** (Chofer) | PWA del Recolector (ruta del día, captura de Pickup) | `route.view_own`, `pickup.create`, `pickup.complete` |
| **Operador** (Planta) | Vista de recepción y reconciliación | `reception.create`, `reception.reconcile` |
| **Administrativo** | Panel de gestión: CRUDs, asignación de rutas, aprobación de correcciones | `user.create`, `generator.manage`, `pickup_correction.approve`, etc. |
| **Gerencia** | Dashboard ejecutivo (KPIs, reportes agregados) | `dashboard.view`, `report.view_all` |

### Reglas transversales sobre permisos

- **Los permisos viven en la base de datos** vía `spatie/laravel-permission`
- **Se evalúan siempre por permiso, nunca por nombre de rol** — backend: `$user->can('pickup.create')`; frontend: composable `use<Feature>Permissions`
- Los nombres de rol son etiquetas para mostrar al usuario, **no son la fuente de verdad de autorización**
- Un mismo usuario puede tener distintos roles en distintos operadores (los roles se asignan por par usuario-operador)

---

## 3. Flujo F1 — Login

**Actores:** todos los roles
**Precondición:** el usuario fue creado previamente por un Administrativo y activó su cuenta vía link de email

### Happy path

1. Usuario abre la app (web o PWA) y ve la pantalla de login
2. Ingresa email y contraseña
3. Sistema valida credenciales contra Laravel Sanctum y, si son correctas, establece sesión en **cookie HttpOnly** (Sanctum cookie-based)
4. Sistema consulta la tabla `operator_user` para obtener los operadores a los que pertenece el usuario
5. **Si tiene un solo operador:** lo setea automáticamente como operador activo, carga permisos Spatie del par (usuario, operador), redirige según rol principal
6. **Si tiene múltiples operadores:** muestra pantalla de selección de operador. Usuario elige, sistema setea contexto, carga permisos correspondientes
7. Redirección por rol principal:
   - Recolector → ruta `/recolector` (PWA)
   - Operador → ruta `/planta` (recepción)
   - Administrativo → ruta `/admin` (dashboard de gestión)
   - Gerencia → ruta `/gerencia` (panel ejecutivo)
   - Generador → ruta `/portal` (portal del generador)

### Reglas críticas

- **Sesión en cookie HttpOnly, nunca en localStorage o sessionStorage** (Artículo III constitución frontend)
- **El operador activo se propaga en cada request en el header `X-Operator-Id`**. El middleware `ResolveOperator` del backend lee el header, valida pertenencia del usuario al operador, y bindea el operador en el container de Laravel (ADR-0003)
- **Los permisos se evalúan por permiso, nunca por rol** (`can('x.y')`)
- **CAA vencido NO bloquea login**: el usuario puede entrar, pero un banner persistente indica que el CAA del operador está vencido y las operaciones principales (crear Pickup, asignar Route, generar troquel) están bloqueadas hasta regularizar
- El timestamp del último login se persiste en `users.last_login_at` para auditoría
- Toda operación de login queda registrada en log de auditoría (`owen-it/laravel-auditing`)

### Flujos alternativos

| Caso | Comportamiento |
|---|---|
| **Credenciales incorrectas** | Mensaje de error genérico ("Email o contraseña incorrectos"), sin distinguir cuál de los dos falló. Se incrementa contador de intentos fallidos |
| **5 intentos fallidos en 15 minutos** | Bloqueo temporal de la cuenta por 15 minutos. Mensaje al usuario indica el bloqueo sin dar detalle de tiempo exacto. Se notifica por email al usuario que su cuenta tuvo intentos fallidos |
| **Usuario sin operadores asignados** | Login OK pero el sistema muestra pantalla informativa: "Tu cuenta no tiene operadores asignados. Contactá al administrador." Sin acceso al resto de la app |
| **Cuenta no activada** (creada pero sin password definida) | Mensaje claro: "Tu cuenta todavía no fue activada. Revisá tu email." Opción de reenviar link de activación |
| **Cuenta suspendida o eliminada** | Mismo mensaje genérico que credenciales incorrectas (no se revela el estado de la cuenta) |
| **CAA vencido del operador activo** | Login OK, banner persistente, operaciones principales bloqueadas vía permiso o policy a nivel de cada acción |

---

## 4. Flujo F2 — Alta de usuario por Admin

**Actor:** Administrativo con permiso `user.create`
**Precondición:** Admin pertenece al menos a un operador y tiene permiso para asignar el rol que va a otorgar

### Happy path

1. Admin accede al módulo de Usuarios desde el panel de gestión
2. Selecciona "Nuevo usuario" y completa el formulario: nombre completo, email, rol principal, operadores a los que pertenece (al menos uno)
3. Sistema valida unicidad del email a nivel global y reglas de pertenencia (el Admin solo puede asignar operadores a los que él mismo pertenece)
4. Sistema crea el usuario con una contraseña temporal aleatoria de un solo uso (nunca mostrada en pantalla) y envía email con link de activación válido por **48 horas**
5. Usuario destinatario abre el link, define su contraseña nueva (cumpliendo política de password — ver sección 9), el sistema activa la cuenta y redirige al login

### Reglas críticas

- **Admin solo puede crear usuarios dentro de operadores a los que él mismo pertenece**
- **El rol asignado debe existir en Spatie** y el Admin debe tener permiso para asignarlo (un Admin no necesariamente puede crear otro Admin — depende de los permisos)
- **La contraseña temporal nunca se muestra en pantalla**, solo se envía vía email al usuario destinatario
- **Link de activación es de un solo uso** y expira en 48 horas. Si expira, se puede reenviar desde la pantalla de "Cuenta no activada"
- El email destinatario es la única fuente de truth de la activación: el Admin no puede activar la cuenta por el usuario
- Toda creación de usuario queda en log de auditoría

### Flujos alternativos

| Caso | Comportamiento |
|---|---|
| **Email ya existe en el sistema** | Mensaje al Admin indicando que el email ya está registrado. Sugerencia: si el usuario debe operar en este operador también, usar la opción "Vincular usuario existente" |
| **Vincular usuario existente** | Admin puede agregar un usuario ya existente al operador (alta en tabla `operator_user` con rol específico para ese operador). No se reenvía link de activación |
| **Link de activación expirado** | Pantalla con opción de "Reenviar link de activación". Sistema invalida el link anterior y genera uno nuevo |
| **Admin intenta asignar rol fuera de los permitidos** | Error de permiso (`user.assign_role_X`), no se crea el usuario |
| **Admin intenta crear usuario en operador al que no pertenece** | Error de permiso, no se crea el usuario |

---

## 5. Flujo F3 — Recuperación y cambio de contraseña

### F3a — Recuperación de contraseña (usuario olvidó password)

**Actor:** usuario no autenticado
**Precondición:** ninguna (no requiere que la cuenta exista — ver regla crítica abajo)

#### Happy path

1. Usuario en pantalla de login hace click en "Olvidé mi contraseña"
2. Ingresa el email asociado a su cuenta
3. Sistema responde siempre con el mismo mensaje genérico: "Si el email existe en nuestro sistema, te enviamos un link para restablecer tu contraseña"
4. Si el email existe en la base, sistema envía email con link de restablecimiento válido por **60 minutos**, de un solo uso
5. Usuario abre el link, define contraseña nueva cumpliendo política de password
6. Sistema invalida todas las sesiones activas del usuario, registra el cambio en auditoría, y redirige al login

#### Reglas críticas

- **El mensaje al usuario nunca confirma si el email existe o no en el sistema.** Esto previene enumeración de usuarios. Se responde siempre lo mismo, exista o no la cuenta
- **El link expira en 60 minutos y es de un solo uso.** Si expira o si ya fue usado, el flujo debe reiniciarse desde "Olvidé mi contraseña"
- Si la cuenta no existe, el sistema igualmente debe simular el tiempo de procesamiento de envío de email (delay artificial) para evitar timing attacks que delaten la existencia o no del email
- El cambio de contraseña vía recuperación **invalida todas las sesiones activas** del usuario (logout forzado en todos los dispositivos)
- Toda recuperación de contraseña queda registrada en log de auditoría
- Si el usuario solicita varios links en corto plazo, solo el último es válido (los anteriores quedan invalidados)

#### Flujos alternativos

| Caso | Comportamiento |
|---|---|
| **Email no existe en sistema** | Mismo mensaje genérico que el happy path. No se envía nada |
| **Link expirado** | Pantalla informativa: "Este link expiró. Solicitá uno nuevo desde 'Olvidé mi contraseña'" |
| **Link ya usado** | Mismo comportamiento que link expirado (no se distingue) |
| **Múltiples solicitudes seguidas** | Rate limit: máximo N solicitudes por email cada M minutos (valores específicos pendientes — ver sección 9) |

### F3b — Cambio de contraseña con usuario autenticado

**Actor:** usuario autenticado
**Precondición:** sesión activa

#### Happy path

1. Usuario accede a su perfil y selecciona "Cambiar contraseña"
2. Ingresa contraseña actual, contraseña nueva y confirmación de la nueva
3. Sistema valida que la contraseña actual sea correcta y que la nueva cumpla política
4. Sistema actualiza la contraseña, invalida las demás sesiones del usuario (deja activa solo la actual) y registra en auditoría

#### Reglas críticas

- **La contraseña actual debe validarse antes de aceptar el cambio** (incluso si la sesión está activa)
- **Cambiar la contraseña cierra todas las demás sesiones del usuario**, deja activa solo la actual
- La nueva contraseña no puede ser igual a la actual

---

## 6. Flujo F4 — CRUDs base de entidades maestras

Este flujo cubre las cuatro entidades maestras necesarias para operar el sistema: **Generador, Chofer, Vehículo, Planta**.

### Patrón común para los cuatro CRUDs

**Listado**
- Admin con permiso correspondiente accede al módulo de la entidad
- Sistema muestra listado paginado filtrado por `operator_id` del operador activo vía global scope Eloquent del trait `BelongsToOperator`
- Filtros y búsqueda básicos (por nombre, CUIT, estado, etc.)

**Alta**
- Admin completa formulario con campos de la entidad
- Sistema valida datos (incluyendo reglas específicas — ver más abajo)
- Sistema persiste con `operator_id` seteado automáticamente por el trait `BelongsToOperator` en el evento `creating`
- Sistema registra en auditoría

**Edición**
- Admin abre detalle de la entidad
- Sistema verifica que la entidad pertenece al operador activo (global scope ya lo garantiza)
- Admin modifica campos permitidos, sistema valida y persiste
- Sistema registra cambios en auditoría

**Baja**
- Admin solicita baja
- **Sistema verifica si la entidad tiene registros asociados activos** (un Generador con Pickups recientes, un Chofer con Routes asignadas, etc.). Si los tiene, ofrece opción de "suspender" en lugar de eliminar
- Si no hay impedimentos, se aplica **soft delete** (`deleted_at`)
- **Nunca se hace baja física**

### Reglas transversales

- **`operator_id` se setea automáticamente** vía trait `BelongsToOperator` — el código de aplicación nunca debe setearlo manualmente
- **Listados siempre filtrados por global scope Eloquent** — nunca queries crudas con `DB::table` que puedan escapar el aislamiento
- **Bajas son lógicas (`deleted_at`)**, nunca físicas
- **Verificación de registros asociados antes de dar de baja** (para evitar romper integridad referencial vía soft delete)
- Todas las operaciones de alta, edición y baja quedan en log de auditoría
- **Tests de aislamiento multi-tenant son obligatorios** para los cuatro CRUDs (constitución Artículo VI)

### Reglas específicas por entidad

#### Generador

| Campo | Validación / regla |
|---|---|
| `cuit` | Validación con dígito verificador, único por sistema |
| `razon_social` | Requerido |
| `categoria` | Enum: `hospital`, `clinic`, `lab`, `other` |
| `estado` | Ciclo `prospect → active ↔ suspended → inactive`. Estado inicial al crear: `prospect` |
| `caa_numero`, `caa_vencimiento` | Requeridos para pasar a `active`. Alerta 30 días antes del vencimiento |
| `default_timezone` | Heredado del operador si no se especifica |

**Reglas críticas:**
- Un Generador en estado `prospect` no puede operar (no se le pueden asignar Pickups)
- Para pasar a `active` debe tener al menos un `GeneratorResponsible` asignado y CAA vigente
- Si el CAA vence, no se cambia el estado automáticamente, pero las operaciones que requieren CAA vigente se bloquean

#### Chofer (Driver)

| Campo | Validación / regla |
|---|---|
| `user_id` | Vinculado a un User. 1:1 dentro del operador (un user puede ser Chofer en N operadores, ver ADR-0014) |
| `numero_licencia` | Único, requerido |
| `vencimiento_licencia` | Requerido. Alerta 30 días antes |
| `training_hazmat_fecha` | Fecha de última capacitación en materiales peligrosos |
| `dias_libres` | JSON con días/franjas no disponibles |

**Reglas críticas:**
- Un Chofer con licencia vencida no puede ser asignado a Rutas (validación en SANA-3)
- Al crear un Chofer, si el User asociado no existe se crea en el mismo flujo (formulario combinado)
- La baja de un Chofer requiere que no tenga Routes activas asignadas

#### Vehículo

| Campo | Validación / regla |
|---|---|
| `patente` | Única por sistema, formato argentino |
| `capacidad_kg` | Numérico positivo |
| `tipos_residuo_permitidos` | Relación n:m con `residue_types` vía pivot `vehicle_residue_type` |
| `caa_numero`, `caa_vencimiento` | Requeridos. Alerta 30 días antes |
| `seguro_vencimiento` | Requerido. Alerta 30 días antes |
| `vtv_vencimiento` | Requerido. Alerta 30 días antes |

**Reglas críticas:**
- Un Vehículo con CAA, seguro o VTV vencidos no puede ser asignado a Rutas (validación en SANA-3)
- La asignación de tipos de residuo permitidos es esencial para la validación de compatibilidad de carga (regla de negocio del Artículo V backend)

#### Planta de tratamiento

| Campo | Validación / regla |
|---|---|
| `nombre` | Requerido |
| `direccion` | Texto libre |
| `latitud`, `longitud` | `DECIMAL(10,7)`, WGS84 |
| `tipos_residuo_que_trata` | Relación n:m con `residue_types` |

**Reglas críticas:**
- Un operador puede tener múltiples plantas (multi-planta soportada)
- Las coordenadas GPS son requeridas para futuras optimizaciones de ruteo

---

## 7. Flujo F5 — Selección y cambio de operador activo

**Actor:** usuario autenticado con pertenencia a múltiples operadores
**Precondición:** sesión activa, `users.operator_user` con al menos 2 registros

### F5a — Selección inicial post-login

Cubierto en F1 paso 6: si el usuario tiene múltiples operadores, se le muestra pantalla de selección antes de redirigir.

### F5b — Cambio de operador en caliente

#### Happy path

1. Usuario autenticado abre menú de usuario (header de la app)
2. Selecciona "Cambiar operador"
3. Sistema muestra lista de operadores a los que pertenece el usuario, con el activo marcado
4. Usuario selecciona un operador distinto
5. Sistema actualiza el operador activo en sesión, **recarga los permisos** correspondientes al nuevo par (usuario, operador)
6. Sistema redirige al landing del rol principal del usuario en ese operador (si los roles difieren entre operadores, el destino puede cambiar)
7. El frontend limpia cualquier estado en memoria asociado al operador anterior (stores Pinia que cachean datos de dominio)

### Reglas críticas

- **El cambio de operador limpia contexto y recarga permisos** — no se conserva nada del operador anterior
- **El header `X-Operator-Id` cambia inmediatamente** y todas las requests subsiguientes usan el nuevo valor
- **Si el rol del usuario en el nuevo operador es distinto**, la redirección post-cambio respeta el nuevo rol (un usuario que es Admin en Operador A y Recolector en Operador B va a `/admin` en A y a `/recolector` en B)
- El cambio queda registrado en log de auditoría
- Los datos en caché del frontend (listados, stores) deben invalidarse al cambiar de operador

### Flujos alternativos

| Caso | Comportamiento |
|---|---|
| **Usuario tiene un solo operador** | La opción "Cambiar operador" no aparece en el menú |
| **Usuario pierde acceso al operador activo** (Admin lo quitó mientras tenía sesión) | Al siguiente request, el middleware `ResolveOperator` detecta la inconsistencia, fuerza logout y muestra mensaje informativo |

---

## 8. Reglas transversales (consolidadas)

Reglas que aplican a todos los flujos de SANA-1 y que deben respetarse en implementación:

### Multi-tenant
- **Toda entidad de dominio lleva `operator_id`** + trait `BelongsToOperator` (global scope + auto-set en `creating`)
- **Middleware `ResolveOperator`** lee el header `X-Operator-Id`, valida pertenencia del usuario al operador, bindea en container
- **Tests de aislamiento entre tenants son obligatorios** para cada feature que toca entidades de dominio (constitución Artículo VI)

### Autenticación y autorización
- **Sanctum cookie-based** (no tokens en JS) — sesión vive en cookie HttpOnly
- **Permisos por permiso, nunca por rol** — `$user->can('x.y')` en backend, composable `use<Feature>Permissions` en frontend
- **Los nombres de rol son etiquetas de presentación**, no fuente de truth de autorización

### Datos y persistencia
- **Bajas son lógicas (`deleted_at`)**, nunca físicas, en todas las entidades de dominio
- **Auditoría con `owen-it/laravel-auditing`** en entidades sensibles (usuarios, generadores, contratos)
- **UUIDs en cliente solo para entidades offline** (Pickup y derivados — no aplica a SANA-1, todas las entidades de SANA-1 son online-only)
- **Timestamps en UTC en DB**, renderizados en `operator.default_timezone`

### Frontend
- **Nunca guardar tokens en localStorage/sessionStorage** (constitución frontend Artículo III)
- **Nunca evaluar permisos en template directamente**, siempre vía composable
- **Selectores de test con `data-test="..."`**, nunca clases Tailwind

---

## 9. Preguntas abiertas y supuestos

Decisiones que faltan tomar o confirmar antes de implementar:

### Bloqueantes (requieren decisión del equipo)

> ⚠️ **PENDIENTE DE CONFIRMACIÓN — Respuestas provisionales de Auth** (repetido de sección 1 para visibilidad)
> Ver `CONTEXTO-SESION-GASTON.md` sección 6.
> 1. ¿Login del Recolector es igual o separado del resto? **Provisional: único con redirección por rol**
> 2. ¿Quién crea usuarios? **Provisional: solo el Admin, sin self-registration**
> 3. ¿Usuario puede pertenecer a N operadores? **Provisional: sí, multi-operador habilitado**

### DECISIÓN — criterio conservador MVP

Las decisiones siguientes se tomaron aplicando criterio conservador: menor complejidad, menor superficie de código, menor riesgo. **No requieren confirmación adicional del equipo para arrancar la implementación**, salvo la nota específica sobre normativa de salud en la política de password.

**1. Política de password**
Mínimo 8 caracteres. Sin requisitos de complejidad (no se exigen mayúsculas, números ni símbolos). Sin expiración periódica. Sin historial de contraseñas anteriores.

> **Nota previa a implementación:** antes de codear esta política, **revisar con un especialista regulatorio si el OPDS, la Ley 24.051 o alguna normativa de salud aplicable exige requisitos específicos** sobre autenticación de usuarios en sistemas que manejan información sanitaria o regulatoria (largo mínimo obligatorio, expiración forzada, MFA obligatorio para ciertos roles, etc.). Si los hay, la política debe ajustarse antes de implementar.

**2. Política de bloqueo por intentos fallidos**
5 intentos fallidos consecutivos bloquean la cuenta por 15 minutos. (Confirma el valor provisional del contexto sección 6.)

**3. Rate limit de recuperación de contraseña**
Máximo 3 solicitudes de recuperación por hora por dirección de email. Solicitudes adicionales se ignoran silenciosamente (no se notifica al usuario que alcanzó el límite — coherente con la regla de F3a de no revelar información sobre la cuenta).

**4. Permisos: solo roles preestablecidos**
El Admin asigna roles, no permisos individuales. No hay UI para asignar permisos granulares en el MVP. Los permisos vienen predefinidos por rol en la seed de la base de datos (`database/seeders/RolesAndPermissionsSeeder.php`). Spatie soporta permisos granulares pero esa superficie de UI queda fuera del MVP.

**5. Roles fijos del sistema**
Los 5 roles del sistema (Generador, Recolector, Operador, Administrativo, Gerencia) son los únicos disponibles. No existe funcionalidad para crear roles custom en el MVP. La tabla `roles` de Spatie se popula vía seed y no se expone para edición por el Admin.

**6. Sin self-service de actualización de perfil**
El Admin gestiona todos los datos de usuario (nombre, email, rol, operadores). Un usuario autenticado **solo puede cambiar su propia contraseña** (flujo F3b ya documentado). No puede editar su nombre, email ni rol desde un perfil propio. Esta restricción evita superficie de validación adicional y flujos de verificación de email en el MVP.

### Fuera de scope del MVP (Won't Have)

- **2FA / MFA** — fuera de MVP salvo indicación explícita del equipo
- **SSO con proveedores externos** (Google, Microsoft, etc.) — fuera de MVP
- **Self-registration de usuarios** — fuera de MVP por decisión provisional
- **Roles dinámicos** definidos por el Admin — fuera de MVP por decisión 5 de esta sección
- **Permisos granulares vía UI** — fuera de MVP por decisión 4 de esta sección
- **Self-service de actualización de perfil** — fuera de MVP por decisión 6 de esta sección

---

## 10. Dependencias y referencias

### ADRs aplicables
- **ADR-0001** — Stack: Laravel 12 + Vue 3 + MySQL
- **ADR-0002** — Auth: Sanctum cookie-based + Spatie laravel-permission
- **ADR-0003** — Multi-tenant a nivel Operador (por columna `operator_id`)
- **ADR-0008** — Modelo de desarrollo: dev + Claude Code sobre andamio DDE

### Artículos de constitución
- **Backend Artículo I** — Stack no negociable
- **Backend Artículo II** — Arquitectura interna (FormRequest → Controller → Service → Model → Resource)
- **Backend Artículo V** — Reglas de negocio críticas (incluye CAA vencido como bloqueante)
- **Backend Artículo VI** — Convenciones de código (permisos por permiso, no por rol)
- **Frontend Artículo I** — Stack
- **Frontend Artículo III** — Auth Sanctum cookie-based
- **Frontend Artículo IV** — Permisos siempre vía composable
- **Frontend Artículo VI** — Operador activo / multi-tenant

### Entidades del modelo de datos involucradas
- `users` — usuarios del sistema
- `operators` — tenants principales (razón social, CUIT, CAA, timezone)
- `operator_user` — pivot n:m de pertenencia usuario-operador
- `roles`, `permissions`, `model_has_roles`, `model_has_permissions` (Spatie) — autorización
- `generators` — generadores de residuos
- `generator_sucursales` — puntos físicos de recolección
- `generator_responsibles` — personas habilitadas para firmar troqueles (CRUD acá, firma en SANA-4)
- `drivers` — choferes (1:1 con users dentro del operador; un user puede ser chofer en N operadores, ver ADR-0014)
- `vehicles` — vehículos
- `vehicle_residue_type` — pivot n:m vehículo ↔ tipo de residuo permitido
- `plants` — plantas de tratamiento
- `residue_types` — catálogo de tipos de residuo (read-only, seed)

### Documentos de referencia
- `CONTEXTO-SESION-GASTON.md` secciones 6 (preguntas bloqueantes) y 7 (flujos diseñados)
- `CONTEXTO-PROYECTO-SANA.md` secciones 5 (ADRs), 6 (modelo de datos), 7 (reglas de negocio críticas)
- `docs/01-disenar/data-model.md` — schema completo
- `docs/01-disenar/moscow.md` — alcance del MVP

---

*Flujo formalizado a partir de `CONTEXTO-SESION-GASTON.md` sección 7. Incluye 6 decisiones cerradas con criterio conservador MVP (sección 9). Pendiente de validación por el equipo: las tres respuestas provisionales de Auth marcadas con ⚠️ y la consulta a especialista regulatorio sobre política de password antes de pasar a `/speckit-specify`.*
