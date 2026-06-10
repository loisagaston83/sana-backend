# Guía del Administrativo — Menús y flujo para que un chofer reciba una ruta de retiro de patógenos

Documento funcional (no técnico) para el rol **Administrativo** de SANA. Explica qué hace cada menú
que ve hoy y el flujo completo para planificar una ruta de recolección de residuos patogénicos y
dejarla disponible para el chofer.

> Alcance: refleja lo implementado a la fecha — SANA-1/2/3, la **gestión de usuarios** (alta y
> asignación de rol, §2) y SANA-4 (troquel y correcciones en el back-office + la **PWA del
> Recolector**, la app del chofer, ya construida). Esta guía cubre lo que hace el **Administrativo**;
> el detalle de la app del chofer se resume en §7.

---

## 1. Quién es el Administrativo y qué ve

El Administrativo es el **back-office del operador**: gestiona los datos maestros y **planifica las
rutas**. Es el único perfil que arma y publica rutas (el chofer sólo las ejecuta).

La visibilidad de cada menú es **por permiso** (no por nombre de rol). Con el rol Administrativo, el
menú lateral muestra:

| Sección | Ítem | Para qué sirve |
|---|---|---|
| **Inicio** | — | Pantalla de entrada del back-office |
| **Gestión** | Usuarios | Alta, listado y **asignación de rol** de los usuarios del operador (detalle en §2) |
| | Generadores | Clientes que generan residuos (hospitales, clínicas, labs). Incluye sus **sucursales** (puntos de retiro) |
| | Flota → Vehículos | Camiones del operador (capacidad, tipos de residuo habilitados, vencimientos CAA/seguro/VTV) |
| | Flota → Choferes | Recolectores del operador (licencia, vínculo con un usuario para login) |
| | Plantas | Plantas de tratamiento (destino de las rutas) |
| **Planificación** | **Rutas** | Armar, publicar y cerrar la **hoja de ruta del día** |
| | **Plantillas** | Definir rutas **recurrentes** (ej. "lunes y miércoles a estos generadores") que se generan solas |
| | **Solicitudes** | Pedidos de recolección **bajo demanda** de una sucursal, para asignar a una ruta |

> Los menús **Recolector / Planta / Gerencia / Portal** NO los ve el Administrativo: corresponden a
> otros roles (cada uno con sus permisos).

---

## 2. Gestión → Usuarios: alta y asignación de rol

Desde **Gestión → Usuarios** el Administrativo administra los usuarios de **su** operador.
Hoy hay tres acciones: **ver el listado**, **dar de alta** y **cambiar el rol**.

### 2.1 Listado
Muestra los usuarios que pertenecen al operador, cada uno con el **rol** que tiene en
este operador y su estado (activo / pendiente de activación).

### 2.2 Alta de usuario
1. Completás **nombre**, **email** y **rol**.
2. **No definís una contraseña**: el usuario nace en estado **"pendiente de activación"** y
   el sistema le envía un **email de activación** para que él mismo defina su contraseña y
   active la cuenta.
3. Queda como **miembro activo del operador** con el rol elegido.

> Acá se da de alta, por ejemplo, el **usuario que después se vincula a un Chofer
> (Recolector)** para que pueda loguearse en su app (ver Precondiciones, punto 4).

### 2.3 Cambiar el rol de un usuario
Le podés cambiar el rol a un usuario del operador. El rol nuevo **reemplaza** al anterior:
un usuario tiene **un solo rol por operador** (no se acumulan).

### 2.4 Qué roles puede asignar el Administrativo
La lista es **cerrada** (vale tanto para el alta como para el cambio de rol):

| Puede asignar | No puede asignar |
|---|---|
| Recolector · Operador · Gerencia · Generador | Administrativo · super-admin |

- El Administrativo **no puede crear ni convertir a nadie en Administrativo** ni en
  super-admin. El alta de un nuevo Administrativo la hace un perfil de plataforma, no esta
  pantalla.
- Si se intenta asignar un rol fuera de la lista, el sistema lo **rechaza**.

### 2.5 Reglas clave a recordar
- **Un rol por usuario por operador**: asignar reemplaza, no suma.
- **No podés cambiarte el rol a vos mismo** (evita auto-elevarte o quedarte sin acceso).
- Solo operás sobre usuarios **de tu operador**.
- Cada cambio queda **auditado**.
- La visibilidad de cada acción es **por permiso**: listar (`user.view`), alta
  (`user.create`), cambio de rol (`role.assign`).

> Nota: por ahora **no** se editan los datos del usuario (nombre/email) desde esta pantalla;
> las acciones disponibles son **alta**, **listado** y **asignación de rol**.

---

## 3. Concepto: qué es una "ruta" y su ciclo de vida

Una **Ruta** es la hoja de ruta de **un día**: una planta destino, un chofer y un vehículo asignados,
y una lista ordenada de **paradas** (las sucursales de los generadores a visitar).

Pasa por estos estados (en una sola dirección):

```
Borrador → Publicada → En curso → Completada → Cerrada
```

- **Borrador**: se puede editar (paradas, chofer, vehículo).
- **Publicada**: queda **bloqueada** para edición y **disponible para el chofer**. Es el hito que
  habilita que el chofer la vea.
- **En curso / Completada**: las maneja el chofer al ejecutar el retiro (SANA-4).
- **Cerrada**: cierre administrativo.

---

## 4. Precondiciones (datos maestros, en "Gestión")

Antes de planificar, tienen que existir y estar en regla (si no, la publicación se bloquea):

1. **Generador activo + Sucursal**: el generador (cliente) con al menos una sucursal (el punto físico
   de retiro). El generador debe tener **CAA vigente**.
2. **Planta de tratamiento**: el destino de la ruta.
3. **Vehículo apto**: con sus vencimientos en regla y los tipos de residuo que puede transportar
   compatibles con lo que trata la planta destino.
4. **Chofer (Recolector)**: dado de alta y **vinculado a un usuario**, para que más adelante pueda
   loguearse en su app y ver la ruta.
5. **Operador con CAA vigente** (la empresa que opera).

---

## 5. Flujo principal: planificar y publicar la ruta del día

Menú **Planificación → Rutas**.

1. **Nueva ruta**: elegí la **planta destino** y la **fecha** de ejecución.
2. **Asigná chofer y vehículo** (manual; el sistema no los sugiere).
3. **Agregá las paradas** con el selector: elegí un **generador** → se listan sus **sucursales** →
   agregá las que correspondan y ordenálas (el orden es el recorrido del chofer).
4. **Guardá**: la ruta nace en **Borrador**.
5. **Publicá** (botón "Publicar" en el detalle). El sistema valida la **guarda de publicación**:
   - tiene al menos una parada;
   - tiene chofer **y** vehículo asignados;
   - el **CAA del operador y de los generadores** de las paradas están **vigentes**;
   - el **vehículo es compatible** con los tipos de residuo que trata la planta destino.
6. Si todo pasa → la ruta queda **Publicada** y **asignada al chofer**. **Ese es el momento en que
   queda disponible para que el chofer la vea.**

Si una validación falla, el sistema lo indica (p. ej. "CAA vencido", "falta chofer o vehículo",
"la ruta no tiene paradas", "tipo de residuo incompatible") y la ruta **permanece en Borrador**.

---

## 6. Variantes según el tipo de operación

### 6.a Rutas recurrentes (≈70% de la operación) — "Plantillas"

Menú **Planificación → Plantillas**.

1. Creá una **plantilla**: nombre, planta destino, **días de la semana** (recurrencia) y las paradas.
2. El sistema **genera automáticamente** las rutas en Borrador para las fechas que correspondan (no
   hay botón "generar ahora"; lo hace un proceso programado).
3. El Administrativo sólo **revisa, asigna chofer/vehículo y publica** esas rutas. Además, una ruta
   apta se **publica sola** al entrar en la ventana de las 24h previas a su ejecución (bloqueo
   automático).

### 6.b Recolección bajo demanda (≈30%) — "Solicitudes"

Menú **Planificación → Solicitudes**.

1. Registrá una **solicitud** para una sucursal (urgencia y ventana horaria preferida).
2. **Asignala a una ruta** existente del día correspondiente (queda "Asignada"), o **cancelala**.

---

## 7. Qué pasa del lado del chofer

- **Back-office (lo de arriba):** al publicar la ruta con el chofer asignado, el sistema la deja
  **disponible para ese chofer** (permiso `route.view_own`).
- **PWA del Recolector (SANA-4) — ya implementada:** la app del chofer (mobile-first, offline) ya
  está construida. El chofer puede:
  - **ver su ruta del día** y sus paradas en orden, incluso **sin señal** (la ruta se cachea en el
    celular);
  - **registrar la recolección** en cada parada: marcar llegada con **GPS**, elegir etiqueta del
    talonario y responsable, cargar ítems (tipo de residuo, bolsas, peso), sacar **foto** y tomar la
    **firma** del responsable;
  - **cancelar una parada** con motivo (no emite troquel);
  - trabajar **offline-first**: cada captura se guarda en el celular y se **sincroniza sola** al
    volver la señal; reintento idempotente (no duplica) y aviso si quedan capturas sin subir hace
    +24 h.
- **Sobre el troquel:** el chofer **no ve el troquel** en su app — al completar la recolección se
  confirma el registro y el **troquel (PDF) lo emite el back de forma asíncrona**. La **descarga del
  troquel** y las **correcciones post-firma** (con segregación de funciones: quien aprueba ≠ quien la
  pidió) son del lado back-office/portal y ya tienen endpoint.

**Resumen de la cadena:**

```
Administrativo: planifica → asigna chofer + vehículo → publica         ✅ (hecho)
        │
        ▼
Ruta publicada y asignada al chofer (route.view_own)                   ✅ (hecho)
        │
        ▼
Chofer: abre la PWA, ve su ruta y registra el retiro (offline)         ✅ (hecho)
        │
        ▼
Troquel (PDF) emitido por el back; descarga desde back-office/portal   ✅ (hecho)
```

---

## 8. Reglas clave a recordar

- La ruta **sólo se edita en Borrador**. Una vez publicada, queda bloqueada.
- **CAA vencido bloquea la publicación** (tanto del operador como de los generadores de las paradas).
- El chofer y el vehículo deben ser **del mismo operador**; lo mismo las sucursales de las paradas.
- La **planta destino** se elige al planificar y no cambia durante la ejecución.
- La autorización es **por permiso**: el Administrativo ve "Planificación" porque tiene
  `route.view` / `route_template.view` / `pickup_request.view`.
