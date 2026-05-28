# Glosario del dominio

Vocabulario del dominio SANA. Todo término que aparezca en código, UI o documentación debe estar acá primero.

---

## A

**Administrativo (rol)**
Usuario del back-office del Operador. Gestiona manifiestos cerrados, reportes mensuales, facturación, excepciones. Acceso amplio en lectura, edición restringida a documentos no cerrados.

**Alta Temprana**
Procedimiento que permite a un Transportista u Operador operar por única vez con un Generador no registrado, mientras se notifica al Generador para que regularice. Caso de uso crítico: bloquearlo dejaría sin solución emergencias y onboarding inicial.

**Autoclave**
Tecnología de tratamiento de residuos patogénicos basada en vapor a alta temperatura y presión. Una de las tecnologías posibles; la elección depende del Operador y la jurisdicción.

---

## B

**Bolsa**
Envase primario del residuo. Codificación regulatoria (Buenos Aires): verde Tipo A 60μ mínimo, roja Tipo B 120μ mínimo.

---

## C

**CAA — Certificado Ambiental Anual**
Habilitación regulatoria que Transportistas y Operadores deben tener vigente. Vigencia máxima 2 años. CAA vencido bloquea creación de Routes y Pickups en SANA (regla replicada de SIMEL).

**Conformidad / Troquel digital**
Ver _Troquel digital_.

**Contract**
Acuerdo comercial entre Operador y Generador. Define `billing_cycle` (mensual/quincenal/per_pickup/threshold) y modelo de tarifa. Tiene `ContractTariff` versionados por vigencia temporal para soportar ajustes por inflación.

**ContractTariff**
Línea de tarifa de un Contract. Conceptos posibles: `per_pickup`, `per_kg_typeA`, `per_kg_typeB`, `per_kg_typeC`, `per_bag_typeA`, `flat_base`, `surcharge_excess`, etc. Versionados con `valid_from` / `valid_until`.

---

## D

**Disposición Final**
Etapa última del flujo: tratamiento que torna inocuo al residuo o destino monetizable (adoquines/baldosas). En el modelo es un estado del lote + evento de cierre. **Etapa 5: zona gris, pendiente de definición del cliente (P43-P48).**

**Driver**
Chofer del Operador (rol Recolector). Tiene atributos operativos: licencia, training de hazmat, zona preferida, días libres. Asociado 1:1 a User **dentro de cada operador** para login en PWA (un mismo User puede ser Chofer en operadores distintos, ver ADR-0014). Entidad separada de User.

---

## G

**Generator (entidad)**
Cliente del Operador: hospital, clínica, laboratorio, farmacia, consultorio. Tiene una o más Sucursales. Atributos: CUIT, razón social, categoría (hospital/clinic/lab/office/pharmacy/vet/other), tamaño (large/medium/small), sector (public/private). Estados: prospect → active ↔ suspended → inactive.

**Generador (rol)**
Usuario con acceso al portal. Puede ver trazabilidad de sus Pickups, descargar reportes mensuales y facturas, ver próximas recolecciones. En fase 2: solicitar PickupRequests.

**GeneratorResponsible**
Persona designada por Sucursal, autorizada a firmar troqueles digitales en pantalla. Identidad atada: nombre, DNI, rol. Solo designados pueden firmar en MVP (D18).

**Gerencia (rol)**
Usuario directivo del Operador. Acceso de lectura amplio. Dashboards y KPIs. Sin permisos operativos.

---

## I

**Invoice**
Factura interna calculada por el motor de facturación. Siempre inicia en estado `draft`. El Admin aprueba antes de emitir. **No integra AFIP en MVP** — produce borrador PDF para el contador.

---

## M

**Manifiesto**
Documento regulatorio que acompaña cada movimiento de residuos peligrosos. En SANA, el equivalente funcional es la combinación de Pickup (evento de recolección) + troquel digital (comprobante firmado) + Reception (recepción en planta). Los seis datos obligatorios del Decreto 450/94 BA están distribuidos en estas entidades.

---

## N

**Notification**
Entidad polimórfica para comunicaciones del sistema. Tipos: `monthly_report`, `invoice_issued`, `route_cancelled`, `pickup_correction_requested`, etc. Canales: email + portal del Generador. Storage de adjuntos en S3 o equivalente.

---

## O

**Operator (tenant)**
Empresa que opera la planta de tratamiento. **Unidad principal de multi-tenant.** Tiene una o más Plants, Drivers, Vehicles, Contracts con Generators. Debe tener CAA vigente. Posee `default_timezone` y `default_currency`.

**Operador (rol)**
Usuario operativo de la Planta. Ejecuta recepciones, pesa residuos, registra tratamientos, cierra manifiestos. Cualquier usuario con este rol del Operator activo puede ejecutar recepción (D25).

**OPDS**
Organismo Provincial para el Desarrollo Sostenible (Buenos Aires). Autoridad de aplicación de residuos peligrosos en territorio bonaerense.

---

## P

**PickupCorrection**
Corrección post-firma sobre un Pickup completado. El Pickup original es inmutable. La corrección requiere aprobación del Admin. Genera un PDF hijo encadenado al original.

**PickupItem**
Detalle de residuos dentro de un Pickup, por tipo. Atributos: `residue_type_id`, `bag_count`, `declared_weight_kg`, `notes`.

**PickupRequest**
Solicitud de recolección bajo demanda de un Generador (~30% del volumen, la mayoría es agenda fija via RouteTemplate). Se asigna a una Route por el Admin.

**PickupTag**
Etiqueta QR de talonario pre-impreso. Ciclo de vida: emitida → asignada a Driver → usada en Pickup → escaneada en planta para identificación. Costo ~USD 5 por talonario de 100 etiquetas.

**Plant**
Planta de tratamiento del Operador. Multi-planta soportada. Cada Route y Reception tienen `plant_id`.

**PWA del Recolector**
Vista offline-first construida con Vue 3 + Service Worker + IndexedDB. Funciona sin conexión. Captura GPS, fotos, peso y firma digital. Sincroniza al recuperar conectividad. Solo la vista del Recolector es offline — el resto del sistema es online-only.

---

## R

**Reception**
Recepción en planta de la carga de un Pickup. Pesa por Pickup (no por PickupItem). Reconcilia contra peso declarado. Flag de discrepancia signed con umbrales 5%/15% (D27, D28).

**Recolector (rol)**
Sinónimo operativo de Driver / Chofer / Transportista. En código: `Driver`. En UI: "Recolector" o "Chofer" según preferencia del cliente.

**ResidueType**
Catálogo interno SANA: código A, B o C. Con tabla `ResidueTypeMapping` a códigos oficiales por jurisdicción (Buenos Aires Tipo A/B/C, CABA 6 categorías, Ley 24.051 códigos Y). Al reportar a organismos, se usan los códigos oficiales.

**Route**
Hoja de ruta concreta de un día. Generada de RouteTemplate (recurrente) + PickupRequests (bajo demanda). Estados: `draft → published → in_progress → completed → closed`. Lock window: 24h antes de ejecución (transición automática DRAFT → PUBLISHED por job programado).

**RouteTemplate**
Plantilla recurrente de ruta (ej. "lunes a estos generadores"). Materializa en Route concreta al planificarse. Mayoría del volumen (~70%).

---

## S

**SIMEL — Sistema de Manifiesto en Línea**
Sistema oficial del gobierno argentino, operado por la DRP. Digitaliza el ciclo completo del manifiesto electrónico. **SANA lo considera competidor y no se integra con él (D-anti-SIMEL, S10 confirmado).** El cliente no usa SIMEL hoy.

**Sucursal**
Punto físico de recolección del Generador. Tiene: alias, dirección completa, lat/lng, teléfono, horarios, pickup_window, instrucciones especiales, jurisdicción, GeneratorResponsibles. La Route visita Sucursales, no Generadores.

---

## T

**Troquel digital**
Comprobante de recolección con valor legal y probatorio. Generado al completar un Pickup: GPS de arrival + cantidad de bolsas + peso real + foto(s) + firma digital del GeneratorResponsible + GPS de completion + timestamp. Formato: PDF `TRQ-{YYMMDD}-{NNNN}`, inmutable. Enviado por email al Generador y disponible en portal.

**TreatmentBatch**
Lote de tratamiento en planta. **Etapa 4: zona gris, pendiente de definición del cliente (P43-P45).** En MVP: placeholder como estado `in_treatment` → `treated` del lote.

---

## V

**Vehicle**
Vehículo del Operador. Atributos regulatorios: plate, tipo, capacidad máxima kg, tipos de residuo permitidos, estados permitidos (solid/liquid), CAA, seguro, VTV. Sistema bloquea asignación si algún doc está vencido (D49).

---

## Términos NO usados (intencionalmente)

- **I1, I2, I3**: clasificación sin base regulatoria. Usar Tipo A/B/C o 6 categorías CABA.
- **RAG, Computer Vision, OR-Tools/VRP**: fuera del MVP.
- **HL7/FHIR**: no aplica.

---

## Historial

- 2026-05-15: versión inicial del triage.
- 2026-05-16: reescrito tras Miro. Agregados: CAA, SIMEL, Sucursal, Vehicle, PickupTag, Alta Temprana, troquel, 5 roles.
- 2026-05-19: versión final del discovery. Ajustados todos los términos según decisiones D1-D66.
