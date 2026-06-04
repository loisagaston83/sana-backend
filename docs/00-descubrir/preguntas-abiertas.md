# Preguntas abiertas

Priorizadas: **bloqueante** / **alta** / **media** / **baja**.

## Bloqueantes (no avanzar a Diseñar sin estas)

| ID | Pregunta | Por qué importa | Responsable |
|---|---|---|---|
| P1 | ¿Cuál es el alcance acordado del primer entregable y para qué fecha? | MVP demo vs plataforma productiva son proyectos distintos | Pablo |
| P2 | ¿Quién es el cliente firmante? ¿SANA SA, Matrice, una nueva sociedad? | Define facturación, dueño del código, branding | Pablo + Walter |
| P3 | ¿El MVP es para Iraola, para Posadas, o para ambos? | Audiencias con prioridades distintas | Pablo |
| P11 | ¿SANA reemplaza, complementa o ignora a SIMEL? | **CERRADA: SANA compite, no se integra. SIMEL no se usa.** | Cerrado |

## Alta prioridad

| ID | Pregunta | Por qué importa | Responsable |
|---|---|---|---|
| P4 | ¿Qué verticales entran al MVP? Solo patogénicos? + hidrocarburos? + minería? | Cada vertical agrega campos y reglas regulatorias | Pablo |
| P5 | ¿Hay módulo móvil nativo en el MVP, o solo web (PWA)? | RN/Flutter es +3-4 semanas | Pablo + dev |
| P6 | ¿IA visible en el MVP (LLM autocompleta manifiestos), o es promesa de roadmap? | LLM básico: 1-2 semanas. Vision + RAG: 2-3 meses | Pablo |
| P12 | ¿Cuán digitalizada está la operativa real hoy? | Define si el producto sustituye procesos manuales o digitales | Operativa SANA |
| P13 | ¿Cómo se hace hoy el seguimiento de la bolsa individual? | Pregunta de trazabilidad real | Operativa SANA |
| P14 | ¿La firma del Generador puede ser digital/en pantalla, o la norma exige firma física? | Viabilidad del flujo end-to-end digital | Legal + asesor regulatorio |
| P15 | ¿Quién genera las rutas hoy y cómo? | Define si el módulo reemplaza o digitaliza | Operativa SANA |
| P60 | ¿Cuál es la fuente de verdad de los "tipos de residuo esperados" en cada Sucursal/parada? | **CERRADA (2026-06-04): Opción A — atributo de la Sucursal (`residue_types` habilitados por sucursal). Acción: modelar el pivote `sucursal_residue_type` antes de SANA-4; SANA-3 quedó con compatibilidad vehículo↔planta. Confirmar con Operativa que el dato vive a nivel Sucursal (no varía por contrato).** | Cerrado |
| P32 | ¿Qué balanzas usan hoy? Modelo, precisión, capacidad máxima | Define si en fase 2 conviene integración Bluetooth | Operativa SANA |
| P33 | ¿Cuántos responsables hay típicamente por sucursal? | UX de selección del responsable en PWA | Operativa SANA |
| P39 | ¿Cómo se identifican las bolsas por Pickup al llegar a planta? | **CERRADA: talonarios QR pre-impresos (D30).** | Cerrado |
| P46 | ¿Cómo se mide la conversión residuo → adoquín? ¿1kg = N adoquines? ¿Hay merma? | Feature mágica #2 (impacto ambiental) | Pablo |
| P47 | ¿Los adoquines se venden? ¿Hay que trackear inventario y ventas? | Posible módulo nuevo grande | Pablo |
| P48 | ¿Qué número se le muestra al Generador como contribución ambiental? | Storytelling del dashboard | Pablo |

## Media prioridad

| ID | Pregunta | Por qué importa | Responsable |
|---|---|---|---|
| P7 | ¿Quién es el Especialista Regulatorio del PDF? ¿Existe contratado? | Sin él, compliance = opinión de developers | Pablo |
| P8 | Estado societario: libros, balances, IGJ, cesión | Sin resolver, facturación en limbo | Walter |
| P9 | ¿Qué datos del paciente entran al sistema? | Si entra PII médica, aplicar Ley 25.326 más rigurosamente | Pablo + Legal |
| P10 | ¿Infra target del MVP? Cloud propio, VPS, on-premise? | **Parcialmente cerrada: servidor propio Matrice (S33)** | DevOps Matrice |
| P16 | ¿Un mismo camión puede transportar distintos tipos de residuos en el mismo viaje? | Cardinalidad del manifiesto múltiple | Operativa SANA |
| P17 | ¿Cómo se entrega hoy el reporte mensual al Generador? | Define si el producto sustituye un canal o agrega uno | Operativa SANA |
| P18 | ¿El CAA lo gestionamos dentro del sistema o solo lo controlamos como precondición? | Gestionar CAA = módulo nuevo | Pablo + Legal |
| P19 | ¿Las 3 features mágicas (trazabilidad, adoquines, reportes) están en el orden correcto para el pitch? | Ordena UX y sprints | Pablo |
| P20 | ¿Hay un dolor #9 no listado? | Completar MoSCoW | Pablo |
| P21 | ¿Cuál es la frecuencia típica de las plantillas? ¿Semanal, quincenal, mensual? | Complejidad del scheduler | Operativa SANA |
| P22 | ¿Qué pasa cuando un Generador con agenda fija no tiene residuos ese día? | Flujo de "parada vacía" | Operativa SANA |
| P23 | Horario exacto de planificación de rutas (¿16hs? ¿18hs?) | Define ventana de sync de la PWA del chofer | Operativa SANA |
| P24 | ¿Qué pasa si el Admin no termina de armar las rutas a tiempo? | Flujo de excepción de planificación | Operativa SANA |
| P25 | ¿El Admin asigna chofer y vehículo manualmente, o el sistema sugiere? | UX de asignación | Operativa SANA |
| P26 | ¿Qué pasa con urgencias dentro de las 24h del bloqueo? | Flujo de excepción crítico | Operativa SANA |
| P27 | ¿El Admin puede desbloquear una ruta dentro de las 24h con permiso especial? | Flujo de emergencia | Pablo |
| P28 | ¿PickupRequest creada dentro de las 24h del día más cercano va automáticamente al día siguiente? | UX de solicitudes urgentes | Operativa SANA |
| P29 | Valor real promedio + máximo histórico de paradas por ruta | Ajustar S16 | Operativa SANA |
| P30 | Número objetivo de choferes para los primeros 12 meses | Dimensionamiento real del MVP | Pablo |
| P31 | ¿Hay choferes con más de una ruta por día? | Ajustar S17 | Operativa SANA |
| P34 | ¿Qué dato del responsable es fuente de verdad para identificarlo? DNI, email, legajo interno? | Modelo de GeneratorResponsible | Operativa SANA |
| P35 | ¿El responsable que firma también tiene login en el sistema? | Define si GeneratorResponsible y User son la misma cosa | Pablo |
| P36 | ¿El Generador puede rechazar una corrección propuesta por el Operador? | Flujo de disputa post-corrección | Pablo + Legal |
| P37 | ¿Cuánto tiempo retroactivo se puede corregir un Pickup? | Política de correcciones | Pablo |
| P38 | ¿Hay turnos en planta? ¿Funciona 24/7 o tiene horarios? | Restricción de horario de recepción | Operativa SANA |
| P40 | Umbrales concretos de tolerancia de discrepancia (5%/15% propuestos) | Ajustar D27 | Pablo + Operativa |
| P41 | ¿La regulación permite transporte mixto A+B+C en el mismo viaje? | Validación al armar Route | Legal + regulatorio |
| P42 | ¿Cuántas etiquetas usa un chofer por jornada? | Tamaño del rango pre-asignado de PickupTags | Operativa SANA |
| P43 | ¿Qué tecnología de tratamiento usa SANA? ¿Autoclave, trituración + hipoclorito? | Modelo de Etapa 4 | Pablo + Operativa |
| P44 | ¿Hay rol específico "Operario de Planta" distinto del rol Operador? | Granularidad de permisos | Pablo |
| P45 | ¿El tratamiento es por lote o continuo? | Modelo de TreatmentBatch | Operativa SANA |
| P49 | ¿El contrato tiene cláusulas de ajuste por inflación? | Versionado de ContractTariff | Pablo |
| P50 | ¿El Operador necesita customizar la plantilla del reporte por Generador? | Módulo de templates | Pablo |
| P51 | ¿Qué sistema contable usa hoy SANA / el Operador objetivo? | Integración futura con AFIP/contabilidad | Pablo |
| P52 | ¿La jurisdicción la define el Generador o la Sucursal? | **Resuelto: por Sucursal (D43)** | Cerrado |
| P53 | ¿Hay generadores que deban registrar volumen además de peso? | Campo adicional en PickupItem | Operativa SANA |
| P54 | El correlativo del troquel se asigna al sincronizar, no al capturar offline. ¿Coincide con expectativa? | UX de numeración | Pablo |
| P55 | ¿Hay convenios formales Operador-Generador aparte del Contract? | Entidad adicional de convenio | Pablo + Legal |
| P56 | ¿El Driver puede operar en distintos Operators? | M:N Driver-Operator vs FK simple | Pablo |
| P57 | ¿Matrice o SANA ya tienen bases inscriptas ante DNPDP? | Ley 25.326, antes de deploy productivo | Pablo + Legal |
| P58 | Presupuesto disponible para infra y herramientas del MVP | Dimensionamiento de infra | Pablo |
| P59 | Specs del servidor Matrice (RAM, disco, OS, Docker/Nginx/MySQL) | Define deploy.md y pipelines | DevOps Matrice |

## Reglas de mantenimiento

- Cuando una pregunta se responda, cambiar prioridad a `Cerrada` con fecha y respuesta.
- Si la respuesta cambia supuestos o riesgos, actualizar esos archivos también.
- No agregar preguntas que el equipo puede responder solo.

## Historial

- 2026-05-15: P1-P10 (triage inicial).
- 2026-05-16: P11-P18 (Miro). P11 cerrada (SIMEL = competidor).
- 2026-05-19: P19-P59 (Rondas 1-4 completas). P39 y P52 cerradas.
- 2026-06-04: P60 (gap "tipos de residuo esperados por parada", emergido en implementación SANA-3). Bloqueante para SANA-4.
