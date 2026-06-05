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
php artisan permission:cache-reset
```

**Rama de la demo (una sola, todo integrado):** `integration/demo` en **ambos repos**.
Junta SANA-3 (rutas) + SANA-2 (sucursales ABM) + SANA-4 (PWA del Chofer + troquel) + el
refresh estético (azul + sweetalert2). Desde acá se demuestra todo sin cambiar de rama.

```bash
# back
git -C sana-back checkout integration/demo
# front
git -C sana-front checkout integration/demo && npm install
```

**Servidores:** back en `http://sanaback.sana.local` (XAMPP/Apache sirve el working dir),
front `http://sanafront.sana.local:5173` (`npm run dev`). Hosts `*.sana.local` → 127.0.0.1.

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
| **Operador (Planta)** | `operador@sana.local` | `/planta` | Placeholder — roadmap SANA-5 |
| **Gerencia** | `gerencia@sana.local` | `/gerencia` | Placeholder — roadmap SANA-7/8 |
| **Generador** | `generador@sana.local` | `/portal` | Placeholder — roadmap SANA-9 |
| **Multi-tenant** | `administrativo.b@sana.local` | Inicio | No ve los datos del Operador A |

> Hoy **tienen pantallas reales el Administrativo y el Chofer**. Los otros tres llegan a un
> placeholder y sirven para contar el roadmap.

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

**2.5 Planificación** (Planificación → Rutas / Plantillas / Solicitudes)
12. **Rutas** → listado (con el **badge de estado**: borrador/publicada/…).
13. **"Nueva ruta"** → completar: **Planta destino**, **Fecha**, **Chofer**, **Vehículo**, y
    en **Paradas** elegir una o más **sucursales en orden** (el selector de paradas) →
    Guardar → queda en **borrador**.
14. Abrir esa ruta y **Publicar** → pasa a **"publicada"**. Decir: *"al publicar se valida
    CAA vigente, compatibilidad vehículo↔planta y que tenga al menos una parada; recién
    publicada el chofer la ve en su app"*.
15. **Plantillas** → mostrar una plantilla recurrente (p. ej. "lunes y jueves"). Decir:
    *"las plantillas generan rutas automáticamente, sin cargarlas a mano"*.
16. **Solicitudes** → mostrar una solicitud **pendiente** → **Asignar a ruta** (toast de
    éxito) o **Cancelar** (modal de confirmación → toast). Decir: *"son pedidos puntuales de
    un generador que el Administrativo mete en la planificación"*.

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

## 4. Cierre — corrección, multi-tenant y roadmap

**4.1 Corrección post-firma (F4)** — *backend listo, UI pendiente*
- Si después de firmar se detecta un error (peso/bolsas), un **Administrativo registra** una
  corrección y **otro Administrativo distinto la aprueba** (**segregación de funciones**); el
  troquel original queda intacto y se genera un comprobante encadenado.
- **Hoy esto vive en el back (endpoints), sin pantalla en el front** → mostrarlo por API
  (Swagger/Postman) o **describirlo de palabra**. Es un buen punto para contar la integridad
  del comprobante.

**4.2 Multi-tenant** — `administrativo.b@sana.local` / `demo1234`
- Login y mostrar que en **Operador B** los listados **no contienen** los datos del Operador
  A. Demuestra el aislamiento por operador (`X-Operator-Id`).

**4.3 Roadmap** — `operador@`, `gerencia@`, `generador@` (todos `demo1234`)
- Llegan a un **placeholder**. Sirven para contar lo que viene: recepción en planta (SANA-5),
  dashboard/reportes (SANA-7/8), portal del Generador (SANA-9).

---

## 5. Orden sugerido (resumen de un vistazo)

1. **Contexto** (30 s): SANA = trazabilidad de residuos patogénicos, multi-operador.
2. **Administrativo** (§2): Usuarios → Generador + Sucursal → Vehículos/Choferes/Plantas →
   Rutas (crear + publicar) → Plantillas → Solicitudes.
3. **Chofer** (§3): ver ruta → una recolección completa con firma → **offline + sync**.
4. **Cierre** (§4): corrección (descripta) → multi-tenant con `administrativo.b` → roadmap.

---

## Apéndice — Usuarios demo (todos `demo1234`)

| Email | Perfil | Uso en la demo |
|---|---|---|
| `administrativo@sana.local` | Administrativo (Op. A) | Back-office completo |
| `chofer.a1@sana.local` | Recolector con ruta hoy | **Flujo del chofer** |
| `recolector@sana.local` | Recolector sin ruta | Estado "no tenés rutas hoy" |
| `operador@sana.local` | Operador/Planta | Placeholder (SANA-5) |
| `gerencia@sana.local` | Gerencia | Placeholder (SANA-7/8) |
| `generador@sana.local` | Generador | Placeholder (SANA-9) |
| `administrativo.b@sana.local` | Administrativo (Op. B) | Aislamiento multi-tenant |
| `superadmin@sana.local` | Super-admin | Cruza operadores (clave: `SANA_SUPERADMIN_PASSWORD`) |
