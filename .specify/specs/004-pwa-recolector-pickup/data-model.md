# Data Model — SANA-4 familia Pickup (Phase 1)

Reconcilia la sección "Recolección" del `data-model.md` heredado con el patrón del repo y los ADRs.
**Diferencia clave vs SANA-1/2/3**: las entidades capturables offline llevan **`uuid` generado en el
cliente** (ADR-0007 / Constitución Art. III) — el server lo **respeta**, no lo autogenera, y los
endpoints de sync son **idempotentes** (mismo uuid → registro existente).

**Convenciones**: `id` bigint interno + `uuid char(36) unique` (API, cliente en las offline);
`operator_id` multi-tenant; timestamps UTC; coordenadas `DECIMAL(10,7)`; soft delete donde se indica;
auditable = owen-it. Motor InnoDB.

---

## pickups

Evento de recolección en una parada. **Raíz del agregado** (con items/attachments). UUID **del cliente**.

| Campo | Tipo | Req | Notas |
|---|---|---|---|
| id | bigint PK | — | interno |
| uuid | char(36) unique | sí | **generado en cliente** (ADR-0007); clave de idempotencia |
| operator_id | FK operators | sí | multi-tenant (BelongsToOperator) |
| route_id | FK routes | sí | la ruta del día (SANA-3) |
| sucursal_id | FK generator_sucursales | sí | parada |
| responsible_id | FK generator_responsibles | no | quién firmó |
| code | string unique | no | TRQ-YYMMDD-NNNN; **se asigna al sincronizar** (no offline) |
| status | enum(pending,arrived,in_progress,completed,cancelled) | sí | máquina de estados |
| arrived_at / arrived_lat / arrived_lng | timestamp / decimal(10,7) | no | GPS al llegar |
| completed_at / completed_lat / completed_lng | timestamp / decimal(10,7) | no | GPS al cerrar (firma) |
| signature_data | text | no | firma (base64) |
| signature_hash | char(64) | no | SHA-256 del comprobante (S29) |
| troquel_pdf_url | string | no | PDF en S3 |
| cancellation_reason | enum(no_responsible_present,no_residues_today,sucursal_closed,refused_signature,other) | no | si cancelada |
| cancellation_notes | text | no | |
| timestamps / soft delete / auditable | | | |

- **Relaciones**: belongsTo Operator/Route/GeneratorSucursal/GeneratorResponsible; hasMany PickupItem,
  PickupAttachment, PickupCorrection.
- **Reglas**: `completed` es **inmutable** (no se edita; sólo PickupCorrection). El `code` y el hash se
  asignan en el sync (lock pesimista sobre `pickup_code_sequences`). CAA vencido bloquea la operación.
- **Índices**: `unique(uuid)` (idempotencia), `idx(operator_id, route_id)`, `idx(route_id)`.

## pickup_items

Detalle por tipo de residuo de un Pickup. UUID cliente.

| Campo | Tipo | Notas |
|---|---|---|
| id / uuid | bigint / char(36) unique | uuid cliente |
| pickup_id | FK pickups (cascade) | |
| residue_type_id | FK residue_types (restrict) | |
| bag_count | smallint unsigned | |
| declared_weight_kg | decimal(8,2) | |
| notes | text nullable | |

## pickup_attachments

Foto(s) del retiro. UUID cliente; archivo en S3.

| Campo | Tipo | Notas |
|---|---|---|
| id / uuid | bigint / char(36) unique | uuid cliente |
| pickup_id | FK pickups (cascade) | |
| type | enum(bags_photo, scale_photo) | |
| file_path | string | S3 |
| file_size / mime_type | int / string | |
| uploaded_at | timestamp | |
| uploaded_by_user_id | FK users | el Recolector |

## pickup_corrections

Corrección post-firma con aprobación (segregación de funciones). UUID cliente (puede originarse en back).

| Campo | Tipo | Notas |
|---|---|---|
| id / uuid | bigint / char(36) unique | |
| pickup_id | FK pickups | |
| field_corrected | string | "bag_count" / "declared_weight_kg" |
| old_value / new_value | string | |
| reason | text | |
| requested_by_user_id | FK users | |
| approved_by_user_id | FK users nullable | **distinto** de requested_by (regla) |
| status | enum(pending, approved, rejected) | |
| approved_at | timestamp nullable | |
| pdf_url | string nullable | PDF hijo encadenado |
| timestamps | | |

- **Regla**: `approved_by_user_id != requested_by_user_id` (segregación). Original **inmutable**.

## pickup_tags

Etiqueta/QR del talonario pre-impreso. **NO offline** (se siembra/gestiona online); el chofer la
descarga al iniciar turno.

| Campo | Tipo | Notas |
|---|---|---|
| id | bigint PK | |
| code | string unique | "OP-001-0123" |
| operator_id | FK operators | |
| assigned_to_driver_id | FK drivers nullable | |
| assigned_at | timestamp nullable | |
| pickup_id | FK pickups nullable | cuando se usa |
| used_at | timestamp nullable | |
| status | enum(issued, assigned, used, lost) | |
| timestamps | | |

## pickup_code_sequences

Correlativo para el código de troquel, por operador y fecha. Lock pesimista al incrementar.

| Campo | Tipo | Notas |
|---|---|---|
| operator_id | FK operators | PK compuesta |
| date | date | PK compuesta |
| last_sequence | int default 0 | `lockForUpdate` al asignar TRQ |

---

## Notas de implementación (clave)

- **UUID cliente**: Pickup/PickupItem/PickupAttachment/PickupCorrection aceptan `uuid` en el payload de
  sync (fillable / validado), a diferencia del `HasUuid` autogenerado de SANA-1/2/3. La idempotencia se
  resuelve con `updateOrCreate(['uuid' => ...], ...)` o un check previo.
- **Multi-tenant**: `operator_id` directo + `BelongsToOperator`. El chofer sólo ve/crea pickups de su
  ruta/operador (`route.view_own`, `pickup.create`, `pickup.complete`).
- **Tipos esperados por parada**: desde `sucursal_residue_type` (P60).
- **Troquel**: `code` + `signature_hash` + `troquel_pdf_url` se completan en el job de generación
  (`GenerateTroquelJob`) tras el sync, no en la captura.
