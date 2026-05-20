# MoSCoW — Priorización del MVP

Fecha: 2026-05-19. Basado en discovery completo (Rondas 1-4).

**Criterio de priorización:** impacto en los 8 dolores documentados del cliente (D1-D8), no complejidad técnica.

---

## Must Have (MVP no funciona sin esto)

### Infraestructura
- [ ] Auth: login/logout con Sanctum cookie-based
- [ ] 5 roles con permisos Spatie: Generador, Recolector, Operador, Administrativo, Gerencia
- [ ] Multi-tenant a nivel Operador (global scope + middleware ResolveOperator)
- [ ] UUIDs generados en cliente para entidades offline

### Entidades core (CRUDs)
- [ ] Operator + Plant (multi-planta)
- [ ] Generator + Sucursal + GeneratorResponsible
- [ ] Driver + Vehicle (con validación de docs regulatorios: CAA, seguro, VTV, licencia)
- [ ] ResidueType + ResidueTypeMapping (catálogo A/B/C con mapeos jurisdiccionales)
- [ ] User con rol asignado por Operator

### Planificación de rutas (cierra D4, D2)
- [ ] RouteTemplate (plantilla recurrente semanal)
- [ ] PickupRequest (solicitud bajo demanda)
- [ ] Route con estados: draft → published → in_progress → completed → closed
- [ ] Lock window automático 24h antes de ejecución (job programado)
- [ ] Asignación manual chofer + vehículo con validaciones (CAA vigente, tipo de residuo compatible)
- [ ] Vista Admin: calendario semanal de rutas + pantalla de asignación con info contextual

### PWA del Recolector offline-first (cierra D2, D3, D4, D6 — feature mágica #1)
- [ ] Service Worker + IndexedDB para vista del Recolector
- [ ] Descarga de Route del día al iniciar turno
- [ ] Flujo de Pickup: arrived → in_progress → completed
- [ ] Captura: cantidad de bolsas por tipo, peso manual, foto de bolsas, foto opcional de balanza
- [ ] Firma digital del GeneratorResponsible en pantalla
- [ ] GPS de arrival + GPS de completion (solo eventos clave, no tracking continuo)
- [ ] Generación de troquel digital PDF: TRQ-{YYMMDD}-{NNNN}
- [ ] Cola de sync con retry + idempotencia por UUID
- [ ] Cancelación de parada con motivo categorizado + notificación al Generador
- [ ] PickupTag: asignación de talonario pre-impreso al chofer + consumo en cada Pickup

### Recepción en planta (cierra D1, D7, D8)
- [ ] Escaneo de PickupTag (QR) para identificar el Pickup entrante
- [ ] Pesada por Pickup con reconciliación contra peso declarado
- [ ] Umbrales: 0-5% silencioso, 5-15% flag, >15% confirmación operario
- [ ] Discrepancia signed (positivo vs negativo)
- [ ] Alerta de 24h desde primer Pickup del día hasta Reception

### Documentación (cierra D2, D3, D6)
- [ ] Email automático del troquel al Generador (PDF adjunto) al completar Pickup
- [ ] Troquel inmutable post-firma
- [ ] PickupCorrection con aprobación de Admin (correcciones post-firma)

### Facturación (cierra D5)
- [ ] Contract por Generador con billing_cycle (monthly/biweekly/per_pickup/threshold)
- [ ] ContractTariff con versionado temporal (valid_from/valid_until)
- [ ] Conceptos: per_pickup, per_kg_typeA/B/C, per_bag_typeA/B/C, flat_base, surcharge_excess
- [ ] Motor de cálculo de Invoice (job programado según billing_cycle)
- [ ] Invoice siempre en estado draft hasta aprobación del Admin
- [ ] Borrador PDF de factura para contador (no AFIP)

### Reportes mensuales (cierra D5 — feature mágica #3)
- [ ] Generación automática de reporte mensual PDF por Generador
- [ ] 5 secciones: detalle de Pickups, resumen agregado, comparativa mes anterior, próximas recolecciones, estado de cuenta
- [ ] 2 placeholders: certificado de disposición final + contribución ambiental (pendiente Etapas 4 y 5)
- [ ] Email automático al Generador con reporte adjunto

### Portal del Generador
- [ ] Login con rol Generador
- [ ] Descarga de reportes mensuales
- [ ] Descarga de facturas / borradores
- [ ] Trazabilidad básica: listado de Pickups del mes

### Dashboard Operador (feature mágica #2 — parcial)
- [ ] KPIs básicos: Pickups del día, rutas activas, excepciones, totales del mes
- [ ] Widget de adoquines/CO2 (placeholder con dato estático hasta definir Etapas 4 y 5)

---

## Should Have (importante, pero MVP funciona sin esto)

- [ ] Vista de Gerencia con KPIs expandidos y comparativas históricas
- [ ] Vista Admin con cola de PickupCorrections pendientes de aprobación
- [ ] Alerta de vencimiento de docs regulatorios (CAA, VTV, seguro) a 30 días
- [ ] Reagendamiento asistido de paradas canceladas
- [ ] Dashboard de discrepancias por chofer/ruta/período para el Admin
- [ ] Exportación de listado de Pickups a Excel
- [ ] Notificaciones in-app (además de email) para eventos críticos
- [ ] Historial de cambios de estado de Route visible para el Admin

---

## Could Have (bueno tener, si queda tiempo)

- [ ] Búsqueda y filtros avanzados en listados del Admin
- [ ] Vista de mapa con sucursales del Generador para planificación visual de rutas
- [ ] QR por bolsa individual (trazabilidad bolsa-a-bolsa) — requiere rediseño de flujo
- [ ] Tracking GPS continuo del Recolector (mapa en tiempo real para Admin)
- [ ] Integración Bluetooth con balanzas portátiles
- [ ] Soporte multi-idioma (Vue I18n) — español rioplatense hardcoded en MVP
- [ ] Template customizable de reporte mensual por Operador
- [ ] Auto-sugerencia de chofer+vehículo al asignar Route (basada en carga semanal + zona)

---

## Won't Have (explícitamente fuera del MVP)

- [ ] Integración con SIMEL (competidor, no se usa)
- [ ] Integración con AFIP / facturación electrónica oficial con CAE
- [ ] RAG sobre normativa regulatoria (motor de compliance)
- [ ] Computer vision para clasificación automática de residuos
- [ ] Optimización de rutas con VRP / OR-Tools
- [ ] App móvil nativa (RN / Flutter)
- [ ] Firma digital con token AFIP / blockchain
- [ ] Integración con PLC / balanzas industriales fijas
- [ ] Etapa 4 (Tratamiento) en detalle — placeholder en MVP
- [ ] Etapa 5 (Disposición final + proceso de adoquines) en detalle — placeholder en MVP
- [ ] Venta / inventario de adoquines
- [ ] HL7 / FHIR
- [ ] Multi-jurisdicción dinámica (motor de reglas) — hardcoded en MVP
- Implementación de agentes IA (orquestador, subagentes, state machine runtime, RAG en producción, vector store) — el diseño está documentado en `docs/01-disenar/agentes/` como referencia para V2 (ver ADR-0009)

---

## Notas

- Los **Must Have** cubren los 8 dolores documentados y las 3 features mágicas.
- Los **Should Have** mejoran la experiencia operativa del Admin pero no son bloqueantes para la demo a Iraola.
- Los **Could Have** son features que el cliente puede pedir tras la demo — tenerlas estimadas.
- Los **Won't Have** están explicitados para gestionar expectativas con Pablo antes de arrancar.
- Las features de Etapas 4 y 5 son **Won't** hasta que Pablo responda P43-P48.
