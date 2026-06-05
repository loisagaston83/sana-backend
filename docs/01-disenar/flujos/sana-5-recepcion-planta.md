# SANA-5 — Recepción en planta — Reconciliación de peso

| Campo | Valor |
|---|---|
| **Ticket Jira** | SANA-5 |
| **Estado** | Diseño (plan técnico — pendiente de implementación) |
| **Fase DDE** | Diseñar |
| **Actor principal** | **Operador** (rol de planta) |
| **Depende de** | SANA-1 (auth + multi-tenant), SANA-4 (Pickup completado con troquel) |
| **ADRs aplicables** | ADR-0001 (stack), ADR-0002 (Sanctum + Spatie), ADR-0003 (multi-tenant), ADR-0004 (modelo Pickup-céntrico) |

> **Alcance de este documento.** Plan **back-first** para que un usuario con rol **Operador** pueda
> loguearse y usar su funcionalidad (recepción en planta). El login, el ruteo a `/planta`, el rol y
> los permisos **ya existen** (SANA-1); lo que falta es **el dominio de recepción**. El front (vista
> `PlantaHome` real) se especifica en una sección aparte, después de cerrar el contrato del back.

---

## 1. Contexto y alcance

La **recepción en planta** es la contraparte del troquel: el `Pickup` que el Recolector completó y
firmó en terreno (SANA-4) llega físicamente a la planta de tratamiento, y el **Operador** lo recibe,
lo **pesa en balanza calibrada** y **reconcilia** ese peso real contra el peso declarado por el chofer.
Cierra el riesgo **D1** del brief ("peso/contenido distinto al declarado") y es el penúltimo eslabón
de la cadena `Generador → Pickup → Recepción → Tratamiento → Disposición` (ADR-0004, S6).

Definición del rol (glosario): *"Operador: usuario operativo de la Planta. Ejecuta recepciones, pesa
residuos, reconcilia contra peso declarado. Cualquier usuario con este rol del operador activo puede
ejecutar recepción (D25)."*

### Qué cubre

- **F1** — Encontrar el Pickup que llegó (por código de troquel / etiqueta, o lista de pendientes).
- **F2** — Abrir la recepción del Pickup (vincula, copia el peso declarado).
- **F3** — Pesar y reconciliar: registrar el peso real, calcular discrepancia y aplicar umbrales.
- **F4** — Consultar recepciones (listado + detalle).

### Qué NO cubre (fuera de SANA-5)

- Tratamiento, disposición final y cierre de manifiesto → fases posteriores.
- Dashboard de discrepancias por chofer/ruta/período para el Admin → **Could-have** (moscow).
- Recepción offline en planta → la planta opera **online** (offline-first es solo del Recolector, ADR-0006).
- Escaneo de QR con cámara real → en MVP el `pickup_tag_code` se ingresa/elige; la cámara es iteración posterior.
- Restricción por turnos/horario de planta → ver P38 (pregunta abierta).

### Dependencias

- **SANA-4**: deben existir Pickups en estado `completed` (con `immutable_at`) para poder recibirlos.
- **SANA-1**: rol `Operador`, permisos `reception.create` / `reception.reconcile`, `ResolveOperator`.

---

## 2. Estado actual (lo que YA existe, no se toca)

| Pieza | Dónde | Estado |
|---|---|---|
| Rol `Operador` + permisos `reception.create`, `reception.reconcile` | `RoleSeeder` / `app/Auth/Permissions.php` | ✅ |
| Usuario demo `operador@sana.local` (rol en Operador A) | `UserSeeder` | ✅ |
| `GET /me/context` (devuelve roles+permisos del operador activo) | `AccountController::context` | ✅ |
| Landing `Operador → /planta` + nav gateado por `reception.*` | front (`landing.ts`, `AppShell`) | ✅ |
| Tabla `receptions` **diseñada** (no migrada) | `data-model.md` | ✅ diseño |
| Vista `/planta` | front `PlantaHome.vue` | ⚠️ placeholder "Próximamente" |

**No hay bloqueo de autenticación** para el Operador (a diferencia del chofer, no tiene policy de
licencia). Hoy entra y ve el placeholder; falta la funcionalidad.

---

## 3. Decisiones cerradas para esta iteración

> **D-SANA5-1 — Sin segregación de funciones.** Crear la recepción y reconciliar el peso los puede
> hacer **el mismo Operador** (coherente con el glosario D25). No se exige que el que pesa sea distinto
> del que abrió la recepción. (Difiere de F4 de SANA-4, donde la corrección de troquel sí exige dos
> personas.) Confirmado con el usuario.

> **D-SANA5-2 — Modelo de dos acciones que usa ambos permisos.**
> - `reception.create` → **abrir** la recepción de un Pickup que llegó (vincula y copia el peso declarado).
> - `reception.reconcile` → **pesar y reconciliar** (ingresar el peso real, calcular discrepancia).
>
> Justificación: separa "este Pickup llegó a planta" de "lo pesé y concilié", da un estado intermedio
> útil (recepción abierta, pendiente de pesar) y aprovecha los dos permisos ya definidos. Como no hay
> segregación, el mismo Operador hace las dos en secuencia.

> **D-SANA5-3 — Umbrales de discrepancia (signed).** `discrepancy_pct = (recibido − declarado) / declarado × 100`.
> - `|pct| ≤ 5%` → OK silencioso (`discrepancy_flagged = false`).
> - `5% < |pct| ≤ 15%` → **flag** (`discrepancy_flagged = true`); se registra, no bloquea.
> - `|pct| > 15%` → flag + **confirmación obligatoria del operario**: `discrepancy_notes` requerido para
>   poder reconciliar (D28). Signo conservado (positivo = llegó más, negativo = llegó menos).
>
> ⚠️ Umbrales **propuestos** (P40, a confirmar con Pablo/Operativa). Se dejan **configurables por
> constante** para ajustarlos sin tocar lógica.

---

## 4. Flujo funcional

**Actor:** Operador · **Precondición:** logueado, operador activo fijado, conectividad.

1. Llega un camión a planta con los retiros de una ruta. El Operador identifica el Pickup a recibir
   **por su código de troquel (TRQ) o la etiqueta del talonario** (escaneo manual / selección de una
   lista de Pickups `completed` sin recepción).
2. Tap **"Abrir recepción"** → `POST /receptions` (`reception.create`). El sistema vincula el Pickup,
   copia `declared_weight_kg` y deja la recepción **pendiente de pesar** (`received_at` nulo).
3. El Operador pesa la carga en balanza y registra el peso real → `PATCH /receptions/{uuid}/reconcile`
   (`reception.reconcile`). El sistema calcula `discrepancy_pct` (signed) y aplica los umbrales (D-SANA5-3).
4. Si `|pct| > 15%`, la app exige una **nota** explicando la diferencia antes de cerrar (D28).
5. La recepción queda **reconciliada** (`received_at` sellado). Visible en el listado, con su flag de
   discrepancia si corresponde.

### Reglas críticas (no negociables, Art. V)

- **Una recepción por Pickup** (`pickup_id` unique). Reabrir el mismo Pickup devuelve la recepción existente.
- **Solo Pickups `completed`** (con `immutable_at`) son recibibles. Un Pickup `cancelled` o no completado se rechaza.
- **El peso real se pesa por Pickup, no por PickupItem** (glosario).
- **`received_at` y la discrepancia usan timestamp/valores del servidor** al reconciliar.
- **Aislamiento multi-tenant**: la recepción hereda `operator_id`; el Pickup, la planta y el usuario
  deben pertenecer al operador activo (`ResolveOperator` + `BelongsToOperator`). Recibir un Pickup de
  otro operador → 404/403.
- **El Pickup es inmutable**: la recepción es un registro **hijo**, no modifica el Pickup ni el troquel.
- **`discrepancy_pct > 15%` exige `discrepancy_notes`** para reconciliar (422 si falta).

---

## 5. Cambios necesarios en el BACK

### 5.1 Migración — `create_receptions_table`

Schema de `data-model.md` (§ Planta), con **dos ajustes** para soportar el modelo de dos acciones:

| Campo | Tipo | Nota |
|---|---|---|
| id | bigint PK | |
| uuid | char(36) unique | server-side (`HasUuid`) |
| operator_id | FK operators | `BelongsToOperator` |
| pickup_id | FK pickups, **unique** | una recepción por Pickup |
| plant_id | FK plants | planta del operador |
| received_by_user_id | FK users | operario que reconcilió |
| declared_weight_kg | decimal(8,2) | copiado del Pickup al abrir |
| received_weight_kg | decimal(8,2) **nullable** | ⚠️ nullable hasta reconciliar (ajuste vs draft) |
| discrepancy_pct | decimal(5,2) **nullable** | ⚠️ nullable hasta reconciliar |
| discrepancy_flagged | boolean default false | |
| discrepancy_notes | text nullable | obligatorio si `|pct| > 15%` |
| pickup_tag_code | string | etiqueta/TRQ usado para identificar |
| received_at | timestamp **nullable** | nulo = recepción abierta sin pesar |
| timestamps / softDeletes | | |

> `received_at IS NULL` distingue **abierta (pendiente de pesar)** de **reconciliada**. Si se prefiere
> un enum `status`, es una alternativa equivalente — se deja como detalle de implementación.

### 5.2 Modelo `app/Models/Reception.php`

- Traits: `BelongsToOperator`, `HasUuid`, `SoftDeletes`, auditable (`owen-it`, como Pickup).
- Relaciones: `pickup()` (BelongsTo), `plant()` (BelongsTo), `receivedBy()` (BelongsTo User), `operator()`.
- Helpers: `isReconciled(): bool` (`received_at !== null`), `isFlagged(): bool`.
- `discrepancy_pct` / `discrepancy_flagged` los setea el **service**, no asignación masiva.

### 5.3 Service `app/Services/Planta/ReceptionService.php`

- `open(array $data): Reception` — valida Pickup `completed` del operador, sin recepción previa
  (idempotente por `pickup_id`); copia `declared_weight_kg`; persiste con `received_at = null`.
- `reconcile(string $uuid, array $data): Reception` — calcula `discrepancy_pct` signed, setea
  `discrepancy_flagged` según umbrales, exige `discrepancy_notes` si `|pct| > 15%`, sella `received_at`
  y `received_by_user_id`.
- Umbrales como constantes (`DISCREPANCY_FLAG_PCT = 5`, `DISCREPANCY_CONFIRM_PCT = 15`).
- Scoping por el global scope de `BelongsToOperator` (no filtrar a mano).

### 5.4 FormRequests

- `OpenReceptionRequest`: `pickup_uuid` (required, existe en operador, Pickup `completed`), `pickup_tag_code` (required), `plant_uuid` (required, del operador).
- `ReconcileReceptionRequest`: `received_weight_kg` (required, numeric, > 0), `discrepancy_notes` (nullable; **required si `|pct| > 15%`** — validación condicional en el service o regla `required_if` calculada).

### 5.5 Endpoints (`routes/api.php`) — middleware `auth:sanctum` + `resolve.operator`

| Método | URI | Controlador | Permiso |
|---|---|---|---|
| GET | `/receptions` | `ReceptionsController@index` | `reception.create` o `reception.reconcile` (lectura del área) |
| GET | `/receptions/{uuid}` | `ReceptionsController@show` | idem |
| POST | `/receptions` | `ReceptionsController@store` | `reception.create` |
| PATCH | `/receptions/{uuid}/reconcile` | `ReceptionsController@reconcile` | `reception.reconcile` |
| GET | `/receptions/pending-pickups` | `ReceptionsController@pendingPickups` | `reception.create` |

> `pending-pickups`: lista de Pickups `completed` del operador **sin** recepción, para que el Operador
> elija cuál recibir (alternativa al escaneo). Devuelve TRQ, sucursal, peso declarado, fecha.

### 5.6 Resources

- `ReceptionResource` (uuid, estado abierta/reconciliada, pesos, discrepancy_pct/flagged/notes, tag, plant, pickup {uuid, code TRQ, sucursal}, received_at, received_by).
- `ReceptionListItemResource` para el index.

### 5.7 Tests feature (gating SANA-5)

- Abrir recepción de un Pickup `completed` → 201; idempotente por `pickup_id` (segunda vez → 200, no duplica).
- Rechazar abrir recepción de un Pickup **no** `completed` (cancelado/pendiente) → 422.
- Reconciliar: cálculo de `discrepancy_pct` signed correcto.
- Umbrales: `≤5%` no flag; `5–15%` flag sin nota; `>15%` **exige** `discrepancy_notes` (422 sin nota).
- Aislamiento multi-tenant: Operador del operador A no puede recibir/leer Pickups ni recepciones del operador B.
- Permisos: sin `reception.create` no abre; sin `reception.reconcile` no reconcilia (403).
- Sin segregación (D-SANA5-1): el mismo usuario abre y reconcilia sin error.

### 5.8 Seeds demo

- Dejar **Pickups `completed` sin recepción** (para que `pending-pickups` muestre algo) + 1–2 recepciones
  ya reconciliadas (una OK, una flagged) para poblar el listado del Operador en la demo.

---

## 6. Front (resumen — se detalla tras cerrar el contrato del back)

Reemplazar el placeholder `PlantaHome.vue` por: listado de recepciones + pendientes de recibir, acción
"Abrir recepción" (elegir Pickup por TRQ/lista), formulario de "Pesar y reconciliar" (peso real → muestra
discrepancia calculada y, si `>15%`, pide nota), service `features/planta/service/receptionsApi.ts` y
tipos. Gateado por `can('reception.create'/'reception.reconcile')`, igual que el resto del shell.

---

## 7. Preguntas abiertas

- **P40** — Umbrales 5%/15%: confirmar con Pablo/Operativa (se implementan configurables igual).
- **P38** — ¿Hay restricción de horario/turno de planta para recibir? (MVP: no se restringe.)
- **Identificación del Pickup**: ¿se prioriza escaneo de TRQ/etiqueta o la lista de pendientes? (MVP: ambas; cámara real más adelante.)
- **Edición/re-pesaje**: ¿una recepción reconciliada puede corregirse (re-pesar)? (MVP propuesto: no; una corrección sería un flujo aparte, análogo a F4.)
- **Efecto de estado**: ¿la recepción debería marcar el Pickup/Route como "recibido"? El Pickup es inmutable y su máquina de estados no contempla "recibido"; MVP: la recepción es solo un registro hijo, sin mutar el Pickup.

---

## 8. Estimación (solo back)

- **MVP demo** (migración + modelo + service con umbrales + endpoints store/reconcile/index/show + tests + seeds; sin `pending-pickups` ni edición): best **1** / likely **2** / worst **3** días.
- **SANA-5 back completo** (+ `pending-pickups`, validaciones finas, auditoría, suite exhaustiva): best **3** / likely **5** / worst **8** días.

---

*Plan de diseño SANA-5. Decisiones cerradas en esta iteración: D-SANA5-1 (sin segregación), D-SANA5-2
(dos acciones: abrir + reconciliar), D-SANA5-3 (umbrales signed configurables). Pendiente de revisión
del equipo antes de pasar a implementación back-first.*
