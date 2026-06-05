# Guía de demo — SANA

Guion **paso a paso, en el orden de la presentación**, para mostrar las principales
funcionalidades de SANA. Cada perfil arranca con su usuario/clave y una secuencia
concreta de qué hacer, qué mostrar y qué decir. El plato fuerte es el **flujo del Chofer**.

> **Contraseña de todos los usuarios demo:** `demo1234` (`SANA_DEMO_PASSWORD` del `.env`).
> Todos en **Operador A** salvo que se aclare. Hay un **Operador B** para mostrar el
> aislamiento multi-tenant.

---

## 0. Preparación

**Datos (back):**

```bash
php artisan migrate:fresh --seed --force        # requiere SANA_DEMO_PASSWORD + SANA_SUPERADMIN_PASSWORD en .env
php artisan db:seed --class=RecolectorDemoSeeder --force   # ruta publicada de HOY para chofer.a1
php artisan db:seed --class=ReceptionDemoSeeder --force    # recepciones demo del Operador (planta, SANA-5)
php artisan db:seed --class=PortalDemoSeeder --force        # vincula generador@sana.local con su Generador (SANA-9)
php artisan permission:cache-reset
```

> **Cola del troquel:** para que el **PDF del troquel se emita** (job asíncrono F5), dejá
> corriendo en el back: `php artisan queue:work`. Sin el worker, las recolecciones quedan
> completadas pero **sin PDF** (el troquel aparece "en proceso" y no se puede descargar).

**Rama de la demo (una sola, todo integrado):** `integration/demo` en **ambos repos**.
Junta SANA-3 (rutas) + SANA-2 (sucursales ABM) + SANA-4 (PWA del Chofer + troquel) +
**SANA-5 (recepción en planta)** + **SANA-9 (portal del Generador)** + el refresh estético
(azul + sweetalert2). Desde acá se demuestra todo sin cambiar de rama.

```bash
# back
git -C sana-back checkout integration/demo
# front
git -C sana-front checkout integration/demo && npm install
```

**Servidores (HTTPS local con mkcert — ADR-0025):** back en `https://sanaback.sana.local`
(XAMPP/Apache con vhost SSL → `public/`), front `https://sanafront.sana.local:5173`
(`npm run dev`). Hosts `*.sana.local` → 127.0.0.1. *Servir sobre HTTPS evita la carrera de
la cookie de sesión cross-subdominio y habilita el service worker de la PWA.*

**Certificados (una sola vez):**

```bash
# 1) instalar la CA local de mkcert en el sistema/navegador (puede pedir admin)
mkcert -install
# 2) generar el cert que cubre ambos subdominios, en sana-front/certs/
mkdir sana-front/certs && cd sana-front/certs
mkcert -cert-file sana.local.pem -key-file sana.local-key.pem sanafront.sana.local sanaback.sana.local localhost 127.0.0.1
```

> El **front** toma `certs/sana.local.pem` solo (Vite lo detecta; si no están, sirve HTTP).
> El **back** (Apache) apunta a esos mismos archivos en un **vhost :443** (ver más abajo).
> `.env`: `VITE_API_BASE_URL=https://sanaback.sana.local` (front) y, en el back,
> `APP_URL`/`APP_FRONTEND_URL` en https, `SANCTUM_STATEFUL_DOMAINS=sanafront.sana.local:5173`,
> `SESSION_SECURE_COOKIE=true` (ver `.env.example`).

> Las otras ramas (`feature/SANA-4-pwa-recolector`, `feature/SANA-2-sucursales-crud`,
> `chore/SANA-ui-refresh`) quedan como las ramas de feature/PR; `integration/demo` es
> descartable, solo para la demo.

**Tip:** el Chofer es una PWA mobile — mostralo con el navegador en **modo dispositivo
(~390px)**.

---

## 1. Perfiles (quién ve qué)

| Perfil | Usuario (`demo1234`) | Aterriza en | Para mostrar |
|---|---|---|---|
| **Administrativo** | `administrativo@sana.local` | Inicio (`/`) | Gestión + Planificación (lo más extenso) |
| **Chofer (Recolector)** | `chofer.a1@sana.local` | PWA (`/recolector`) | Ruta del día + captura (la estrella) |
| **Operador (Planta)** | `operador@sana.local` | `/planta` | Recepción + reconciliación de peso (SANA-5) |
| **Generador (cliente)** | `generador@sana.local` | `/portal` | Portal: ver y descargar sus troqueles (SANA-9) |
| **Gerencia** | `gerencia@sana.local` | `/gerencia` | Placeholder — roadmap SANA-7/8 |
| **Multi-tenant** | `administrativo.b@sana.local` | Inicio | No ve los datos del Operador A |

> Hoy **tienen pantallas reales el Administrativo, el Chofer, el Operador (planta) y el
> Generador (portal)**. Solo **Gerencia** sigue en placeholder (roadmap de reportes).

---

## 2. Guion — Perfil Administrativo

**Usuario:** `administrativo@sana.local`  **Clave:** `demo1234`

> Idea fuerza para narrar: *"el Administrativo arma todo lo que después el chofer ejecuta
> en la calle"*. Hilo: **Generador → Sucursal (parada) → Ruta (chofer + vehículo + planta) →
> publicar → el chofer la recibe en la app"**.

**2.1 Ingreso**
1. Login con el usuario de arriba → aterriza en **Inicio**.
2. Mostrar el **menú lateral**: secciones **Gestión** y **Planificación**, y arriba el
   **operador activo** ("Operador A"). Decir: *"todo lo que veo está acotado a este operador"*.

**2.2 Usuarios** (Gestión → Usuarios)
3. Mostrar el **listado de usuarios** del operador (nombre, email, estado).
   > Aclaración honesta: este módulo hoy es **solo lectura** (ver el padrón). El alta de
   > usuarios/invitaciones es parte del roadmap — buen pie para mencionarlo.

**2.3 Generadores** (Gestión → Generadores) — *el bloque más rico*
4. Mostrar el **listado** de generadores (razón social, CUIT, categoría, estado).
5. **"Nuevo generador"** → completar, p. ej.:
   - Razón social: `Clínica Demo Norte` · CUIT: `30-71500001-7` · Categoría: `clinic` ·
     Tamaño: `medium` · Sector: `private`.
   - Guardar → **toast de éxito** (sweetalert2). Aparece en el listado.
6. Abrir el **detalle** del generador recién creado.
7. En la sección **Sucursales** → **"Nueva sucursal"** → completar, p. ej.:
   - Alias: `Sede Centro` · Calle/Número: `Av. Mitre 1234` · Ciudad: `San Isidro` ·
     Provincia: `Buenos Aires` · CP: `1642` · Jurisdicción: `Buenos Aires (provincia)` ·
     Lat/Long: `-34.47 / -58.52`.
   - Guardar → toast. Decir: *"esta sucursal es una **parada** posible de una ruta"*.
8. (Opcional) Mostrar la **baja** de una sucursal → aparece el **modal de confirmación**
   (sweetalert2) → confirmar → toast. (Resalta el detalle de UX moderno.)

**2.4 Flota y plantas** (Gestión → Vehículos / Choferes / Plantas)
9. **Vehículos** → listado → **"Nuevo vehículo"**, p. ej.: patente `AB123CD`, tipo `pickup`,
   capacidad `1000` kg, tipos de residuo que transporta, CAA. Decir: *"el vehículo declara
   qué puede transportar y su CAA; al publicar una ruta se valida la compatibilidad"*.
10. **Choferes** → listado → abrir un chofer (está **vinculado a un usuario** con rol
    Recolector). Decir: *"este chofer es el que va a ver su ruta en la app del celular"*.
11. **Plantas** → listado → mostrar/crear una planta de tratamiento (**destino** del residuo).

**2.5 Rutas** (Planificación → Rutas)
12. **Rutas** → listado (con el **badge de estado**: borrador/publicada/… y la **columna de
    progreso** del chofer cuando la ruta ya está en curso).
13. **"Nueva ruta"** → completar: **Planta destino**, **Fecha**, **Chofer**, **Vehículo**, y
    en **Paradas** elegir una o más **sucursales en orden** (el selector de paradas) →
    Guardar → queda en **borrador**.
14. Abrir esa ruta y **Publicar** → pasa a **"publicada"**. Decir: *"al publicar se valida
    CAA vigente, compatibilidad vehículo↔planta y que tenga al menos una parada; recién
    publicada el chofer la ve en su app"*.

**2.6 Plantillas** (Planificación → Plantillas)

> **Qué hace:** una **plantilla de ruta** es una ruta **recurrente** (un conjunto fijo de
> paradas + planta/chofer/vehículo sugeridos) que el sistema **materializa solo** en rutas
> concretas para las fechas que corresponden (comando `routes:materialize`, ADR-0024). Sirve
> para no cargar a mano las rutas que se repiten todas las semanas.

15. **Plantillas** → mostrar el **listado** y abrir/crear una, p. ej. **"Ruta Norte — lunes
    y jueves"**: elegir planta, chofer/vehículo sugeridos y las **paradas en orden**.
16. Decir: *"esto no es una ruta; es el molde. El sistema genera las rutas concretas de cada
    lunes y jueves automáticamente"*. (Si querés mostrarlo en vivo, en el back:
    `php artisan routes:materialize` → aparece una ruta nueva en **Rutas**.)

**2.7 Solicitudes** (Planificación → Solicitudes)

> **Qué hace:** una **solicitud de recolección** (PickupRequest) es un **pedido puntual /
> bajo demanda** de un generador, fuera de la planificación recurrente ("vengan a retirar
> esta semana"). El Administrativo las ve **pendientes** y las **asigna a una ruta** (entran
> a la planificación) o las **cancela**. Es el canal ad-hoc, complementario de las plantillas.

17. **Solicitudes** → mostrar el listado con una solicitud **pendiente** (generador +
    sucursal + fecha pedida).
18. **Asignar a ruta** → elegir una ruta del día → **toast de éxito**: la solicitud pasa a
    **asignada** y esa parada queda en la ruta. *(O bien **Cancelar** → modal de confirmación
    → toast.)* Decir: *"así un pedido suelto del cliente entra a la operación del día"*.

---

## 3. Guion — Perfil Chofer (Recolector)  ← plato fuerte

**Usuario:** `chofer.a1@sana.local`  **Clave:** `demo1234`  *(navegador en modo mobile)*

> `chofer.a1` ya tiene una **ruta publicada de hoy** (sembrada por `RecolectorDemoSeeder`).
> No usar `recolector@sana.local`: tiene el rol pero **no** tiene chofer/ruta → solo muestra
> el estado "no tenés rutas hoy" (útil como variante, ver 3.6).

**3.1 Inicio de turno (F1 — ver la ruta)**
1. Login → aterriza directo en la **PWA** (`/recolector`), con su layout mobile.
2. Mostrar la **ruta del día**: encabezado del turno (fecha, planta, vehículo) y las
   **paradas en orden**, cada una con sucursal, dirección, ventana, **tipos de residuo
   esperados** y responsables.

**3.2 Ejecutar una recolección (F2) → Troquel**
3. Tocar una parada.
4. **Registrar llegada** → toma **GPS** + hora.
5. Elegir la **etiqueta del talonario** (QR pre-asignado).
6. Elegir el **responsable que firma**.
7. Cargar **ítems**: tipo de residuo + cantidad de bolsas + peso (p. ej. `Patogénico B`,
   `4` bolsas, `12.5` kg).
8. Sacar **foto** del retiro.
9. **Firma** del responsable en pantalla.
10. **Completar** → mensaje *"Recolección registrada — el troquel se está emitiendo"*.
11. Volver a la ruta → la parada queda **✓ sincronizada**.

> Decir: *"al completar, el servidor asigna el código de troquel (TRQ), genera el PDF con
> hash y lo manda por email al responsable; todo con valor probatorio"*.

**3.3 Variante — cancelar una parada (F2b)**
12. En otra parada → **cancelar** eligiendo un motivo (sucursal cerrada, sin residuos…) →
    queda **cancelada, sin troquel**.

**3.4 Variante — offline + sincronización (la más vistosa)**
13. Cortar la red (DevTools → Network → **Offline**) **con la app abierta**.
14. Completar una recolección → queda **"pendiente"** (no se pierde; el header muestra
    "Sin conexión" / "N sin sincronizar").
15. Volver a poner la red → **se sincroniza sola** → la parada pasa a **"sincronizada"**.
    > Decir: *"el chofer trabaja sin señal y la app sube todo cuando vuelve la conexión, sin
    > duplicar"*.

**3.5 Variante — conflicto / banner 24h** (opcional)
16. Si se reutiliza un talonario ya usado → la captura queda marcada como **"conflicto"**
    sin frenar el resto. Y hay un **banner** si quedan capturas sin sincronizar +24 h.

**3.6 Variante — sin ruta** (opcional)
17. Login con `recolector@sana.local` → **"No tenés rutas asignadas para hoy"**.

---

## 4. Guion — Perfil Operador (Planta)  — SANA-5

**Usuario:** `operador@sana.local`  **Clave:** `demo1234`

> **Qué hace:** el residuo recolectado por el chofer **llega a la planta**; el Operador lo
> **recibe** y **reconcilia el peso real** (balanza) contra el peso **declarado** por el
> chofer. Es la contracara del troquel: cierra el riesgo "me declararon un peso distinto al
> que llegó".

**4.1 Pendientes de recibir**
1. Login → aterriza en **`/planta`** ("Recepción en planta").
2. Mostrar **"Pendientes de recibir"**: los Pickups **completados** que todavía no se
   recibieron (sucursal, código de troquel, peso declarado).

**4.2 Recibir y pesar (las dos acciones)**
3. En un pendiente → **"Recibir"**: abre la recepción y **copia el peso declarado**.
4. **"Pesar"** → ingresar el **peso recibido**. Mostrar la **discrepancia en vivo**:
   - dentro de **±5%** → verde (OK);
   - entre **5% y 15%** → ámbar (queda **flaggeada**);
   - más de **15%** → rojo y **exige una nota** para confirmar.
5. **Confirmar recepción** → toast. Aparece en **"Recepciones"** con su **badge de
   discrepancia** y estado **Reconciliada**.

> Decir: *"el mismo operario recibe y concilia (sin segregación); el sistema marca las
> diferencias de peso por umbrales para auditarlas"*. El seed ya deja **1 recepción
> reconciliada (con discrepancia)** y **1 pendiente** para mostrar ambos estados.

---

## 5. Guion — Perfil Generador (Portal)  — SANA-9

**Usuario:** `generador@sana.local`  **Clave:** `demo1234`

> **Qué hace:** es el **portal del cliente**. El Generador entra y ve **sus** recolecciones y
> **descarga el troquel** (comprobante) de cada una. **Read-only** y **acotado a sus propios
> generadores** (no ve los de otros clientes del mismo operador).

**5.1 Mis troqueles**
1. Login → aterriza en **`/portal`** ("Mis troqueles").
2. Mostrar la tabla: **fecha, sucursal, código TRQ, peso declarado** y la acción de
   **descarga** del PDF (o **"En proceso"** si el troquel todavía no se emitió).
3. Si hay un troquel emitido → **"Descargar"** → abre el **PDF**. Decir: *"el cliente tiene
   su comprobante a mano, sin pedírselo a nadie"*.

> **Aislamiento:** mencionar que este portal suma un **segundo nivel de seguridad** sobre el
> multi-tenant: aunque el usuario pertenece al Operador A, **solo ve los troqueles de SU
> generador**, no los de otros clientes del mismo operador.
>
> **Para que la descarga funcione en vivo:** el troquel debe estar emitido → completá una
> recolección por el flujo del chofer con `queue:work` corriendo (ver §6). Si no, la fila
> aparece como **"En proceso"**.

---

## 6. El troquel — de punta a punta (qué perfiles lo tocan)

El **troquel** es el **comprobante digital** de una recolección (equivalente al manifiesto):
lleva **código TRQ** correlativo, **GPS**, **firma**, **foto**, **timestamp del servidor** y
un **hash SHA-256**. **No se carga a mano** — se origina y circula así:

| Momento | Perfil | Qué pasa |
|---|---|---|
| **Captura** (F2) | **Chofer** | Carga los datos en la app (GPS, talonario, responsable, ítems, foto, firma) y **completa** la parada. |
| **Emisión** (F5) | **Sistema** (job) | Al completarse, el back asigna el **código TRQ** (correlativo por operador/día), **renderiza el PDF**, calcula el **hash** y lo **manda por email** al responsable. *(Requiere `queue:work`.)* |
| **Firma / recepción del comprobante** | **Generador** | El **responsable** firma en campo; el **cliente** lo recibe por email y lo **ve/descarga en su portal** (§5). |
| **Conciliación** | **Operador (planta)** | Al recibir el residuo, reconcilia el peso del Pickup que respalda ese troquel (§4). |
| **Consulta / corrección** | **Administrativo** | Lo **descarga desde el detalle de la ruta** (botón "Descargar troquel" en la parada recolectada); si hubo un error, registra una **corrección** que encadena un comprobante hijo (§8.1). |

> **Inmutabilidad:** una vez emitido, el troquel **no se modifica**; una corrección genera un
> **PDF hijo encadenado** y el original queda intacto. El **hash** permite verificar que el
> PDF no fue alterado.

---

## 7. Seguridad del sistema — qué mencionar en la demo

Puntos para transmitir solidez (todos reales en el código, con tests):

- **Autenticación:** sesión **cookie-based con Sanctum** (no hay tokens en `localStorage`),
  protección **CSRF**, **throttling** del login (6 intentos/min) y respuestas
  **anti-enumeración** en recuperación/activación (no revelan si el email existe).
- **Autorización por permiso, no por rol:** cada acción se gatea por un **permiso** concreto
  (`route.view`, `reception.reconcile`, `troquel.view`, …) con spatie/laravel-permission. Los
  permisos pueden migrar entre roles sin tocar código.
- **Aislamiento multi-tenant:** todo está acotado al **operador activo** (`X-Operator-Id` +
  *global scope* en cada modelo), con **tests automáticos de aislamiento**. El **portal del
  Generador** agrega un **segundo nivel** (cada cliente ve solo lo suyo).
- **Integridad y valor probatorio:** el Pickup completado es **inmutable**; el troquel lleva
  **hash SHA-256** (verificable byte a byte) y **timestamp del servidor** (no del dispositivo,
  que podría estar adulterado).
- **Segregación de funciones:** una corrección de troquel la **registra un Admin** y la
  **aprueba otro distinto** (control anti-fraude, exigible en auditorías OPDS).
- **Auditoría:** los modelos sensibles quedan **auditados** (owen-it/laravel-auditing): quién
  hizo qué y cuándo.
- **Idempotencia offline:** las capturas usan **UUID de cliente**; reenviar la misma no
  duplica (clave para el trabajo sin señal del chofer).

> **Honestidad técnica (decir si preguntan):** en desarrollo corre sobre **HTTP**; en
> producción va con **HTTPS/TLS** (las cookies cross-subdominio lo requieren). Es lo único
> pendiente de infra para el endurecimiento final.

---

## 8. Cierre — corrección, conflicto, multi-tenant y roadmap

**8.1 Corrección post-firma (F4)** — *backend listo, UI pendiente*
- Si después de firmar se detecta un error (peso/bolsas), un **Administrativo registra** una
  corrección y **otro Administrativo distinto la aprueba** (**segregación de funciones**); el
  troquel original queda intacto y se genera un comprobante encadenado.
- **Hoy esto vive en el back (endpoints), sin pantalla en el front** → mostrarlo por API
  (Swagger/Postman) o **describirlo de palabra**. Es un buen punto para contar la integridad
  del comprobante.

**8.2 Conflicto de sincronización (F3) y su resolución** — *el chofer lo ve; el Admin lo resuelve*
- **Cuándo pasa:** el chofer captura **offline** y, al volver la señal, el back **rechaza**
  la sincronización porque cambió algo en el medio: el **responsable que firmó quedó
  inactivo**, o el **talonario ya fue usado** por otro Pickup sincronizado antes. La captura
  **no se pierde**: queda marcada como **"conflicto"** y **no frena** el resto de la cola.
- **Cómo mostrarlo en la demo:** la forma más simple es **reutilizar un talonario ya usado**
  en una segunda recolección (o desactivar al responsable entre la captura offline y el sync).
  En la app del chofer, esa parada aparece con **badge "Conflicto"**; **"Sincronizar ahora"**
  reintenta (un conflicto **transitorio** —p. ej. CSRF vencido— se recupera; uno **de negocio**
  persiste hasta que se corrige la causa).
- **Quién lo resuelve:** el **Administrativo**. Opciones de diseño: **reactivar** al
  responsable para validar retroactivamente, **reasignar** la firma a otro responsable (genera
  una corrección F4) o **cancelar** el Pickup con justificación. *La marca de conflicto en la
  app del chofer está implementada; el **panel de resolución del Admin es roadmap** →
  describirlo de palabra.* Punto fuerte: *"el sistema nunca pierde el dato de campo y deja la
  decisión en manos de una persona, auditada"*.

**8.3 Multi-tenant** — `administrativo.b@sana.local` / `demo1234`
- Login y mostrar que en **Operador B** los listados **no contienen** los datos del Operador
  A. Demuestra el aislamiento por operador (`X-Operator-Id`). Reforzar con §7 (seguridad).

**8.4 Roadmap** — lo que sigue
- **Gerencia** (`gerencia@sana.local`) llega a un **placeholder**: dashboard e informes
  mensuales (SANA-7/8).
- Sobre lo ya hecho, falta el **panel de resolución de conflictos** del Admin (§8.2) y, en el
  portal, los **reportes/facturas** del Generador. La recepción en planta (SANA-5) y el portal
  de troqueles (SANA-9) **ya están operativos** (§4 y §5).

---

## 9. Orden sugerido (resumen de un vistazo)

Sigue el **ciclo de vida del residuo**: se planifica → se recolecta → llega a planta → el
cliente lo consulta.

1. **Contexto** (30 s): SANA = trazabilidad de residuos patogénicos, multi-operador.
2. **Administrativo** (§2): Usuarios → Generador + Sucursal → Vehículos/Choferes/Plantas →
   Rutas (crear + publicar) → **Plantillas** → **Solicitudes**.
3. **Chofer** (§3): ver ruta → una recolección completa con firma (**se emite el troquel**) →
   **offline + sync**.
4. **Operador / Planta** (§4): recibir esa recolección y **reconciliar el peso**.
5. **Generador / Portal** (§5): el cliente **ve y descarga su troquel**.
6. **El troquel de punta a punta** (§6) y **Seguridad** (§7): hilos transversales para
   reforzar trazabilidad e integridad (se pueden ir mencionando durante los pasos anteriores).
7. **Cierre** (§8): corrección (descripta) → **conflicto y su resolución** → multi-tenant con
   `administrativo.b` → roadmap (Gerencia).

---

## Apéndice — Usuarios demo (todos `demo1234`)

| Email | Perfil | Uso en la demo |
|---|---|---|
| `administrativo@sana.local` | Administrativo (Op. A) | Back-office completo |
| `chofer.a1@sana.local` | Recolector con ruta hoy | **Flujo del chofer** |
| `recolector@sana.local` | Recolector sin ruta | Estado "no tenés rutas hoy" |
| `operador@sana.local` | Operador/Planta | **Recepción + reconciliación de peso (SANA-5)** |
| `gerencia@sana.local` | Gerencia | Placeholder (SANA-7/8) |
| `generador@sana.local` | Generador | **Portal: ver/descargar sus troqueles (SANA-9)** |
| `administrativo.b@sana.local` | Administrativo (Op. B) | Aislamiento multi-tenant |
| `superadmin@sana.local` | Super-admin | Cruza operadores (clave: `SANA_SUPERADMIN_PASSWORD`) |
