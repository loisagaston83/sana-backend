# Guía del Administrativo — Menús y flujo para que un chofer reciba una ruta de retiro de patógenos

Documento funcional (no técnico) para el rol **Administrativo** de SANA. Explica qué hace cada menú
que ve hoy y el flujo completo para planificar una ruta de recolección de residuos patogénicos y
dejarla disponible para el chofer.

> Alcance: refleja lo implementado a la fecha (SANA-1/2 + SANA-3). La **pantalla del chofer** (donde
> efectivamente "ve" su ruta en el celular) es la **PWA del Recolector — SANA-4**, todavía en
> construcción. Al final se aclara qué parte del flujo ya está y qué falta.

---

## 1. Quién es el Administrativo y qué ve

El Administrativo es el **back-office del operador**: gestiona los datos maestros y **planifica las
rutas**. Es el único perfil que arma y publica rutas (el chofer sólo las ejecuta).

La visibilidad de cada menú es **por permiso** (no por nombre de rol). Con el rol Administrativo, el
menú lateral muestra:

| Sección | Ítem | Para qué sirve |
|---|---|---|
| **Inicio** | — | Pantalla de entrada del back-office |
| **Gestión** | Usuarios | Alta/edición de usuarios del operador |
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

## 2. Concepto: qué es una "ruta" y su ciclo de vida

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

## 3. Precondiciones (datos maestros, en "Gestión")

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

## 4. Flujo principal: planificar y publicar la ruta del día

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

## 5. Variantes según el tipo de operación

### 5.a Rutas recurrentes (≈70% de la operación) — "Plantillas"

Menú **Planificación → Plantillas**.

1. Creá una **plantilla**: nombre, planta destino, **días de la semana** (recurrencia) y las paradas.
2. El sistema **genera automáticamente** las rutas en Borrador para las fechas que correspondan (no
   hay botón "generar ahora"; lo hace un proceso programado).
3. El Administrativo sólo **revisa, asigna chofer/vehículo y publica** esas rutas. Además, una ruta
   apta se **publica sola** al entrar en la ventana de las 24h previas a su ejecución (bloqueo
   automático).

### 5.b Recolección bajo demanda (≈30%) — "Solicitudes"

Menú **Planificación → Solicitudes**.

1. Registrá una **solicitud** para una sucursal (urgencia y ventana horaria preferida).
2. **Asignala a una ruta** existente del día correspondiente (queda "Asignada"), o **cancelala**.

---

## 6. Qué pasa del lado del chofer (y qué falta)

- **Ya implementado (back-office):** todo el flujo de arriba. Al publicar la ruta con el chofer
  asignado, el sistema la deja **disponible para ese chofer** (permiso `route.view_own`).
- **Pendiente (SANA-4 — PWA del Recolector):** la **pantalla en la que el chofer efectivamente ve y
  ejecuta su ruta** desde el celular (offline, con registro del retiro y el troquel digital). Es la
  pieza que **cierra** la frase "el chofer visualiza la ruta". Hoy el back ya expone el permiso y la
  ruta queda asignada; la app del chofer se construye en SANA-4.

**Resumen de la cadena:**

```
Administrativo: planifica → asigna chofer + vehículo → publica  ✅ (hecho)
        │
        ▼
Ruta publicada y asignada al chofer (route.view_own)            ✅ (hecho)
        │
        ▼
Chofer: abre la PWA y ve su ruta del día                        ⏳ SANA-4 (pendiente)
```

---

## 7. Reglas clave a recordar

- La ruta **sólo se edita en Borrador**. Una vez publicada, queda bloqueada.
- **CAA vencido bloquea la publicación** (tanto del operador como de los generadores de las paradas).
- El chofer y el vehículo deben ser **del mismo operador**; lo mismo las sucursales de las paradas.
- La **planta destino** se elige al planificar y no cambia durante la ejecución.
- La autorización es **por permiso**: el Administrativo ve "Planificación" porque tiene
  `route.view` / `route_template.view` / `pickup_request.view`.
