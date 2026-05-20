# Brief — SANA MVP

**Última actualización:** 2026-05-19
**Estado:** Cerrado (Fase Descubrir completa). Pendiente validación de 4 preguntas bloqueantes con Pablo.

## Resumen ejecutivo

SANA es una plataforma SaaS de trazabilidad y gestión de residuos especiales (vertical inicial: patogénicos, Argentina). El primer entregable es un MVP demo-able para validar con inversores (Iraola) y oportunidades concretas (Posadas). El caso piloto elegido es **Hoja de Ruta — Vista Transportista**.

**Propuesta de valor en una frase:**
> SANA digitaliza lo que hoy se hace en papel y Excel, entrega prueba forense de cada recolección (GPS + firma + foto + timestamp) y convierte residuos tratados en valor monetizable (adoquines), generando reportes mensuales automáticos.

## Problema

La gestión de residuos patogénicos en Argentina opera con papel + Excel. Sin trazabilidad, sin prueba de recolección, sin reportes automáticos. El sistema oficial (SIMEL) existe pero no se usa por desconfianza política y porque la obligación regulatoria está débilmente fiscalizada.

## Usuarios

Cinco roles: Generador, Recolector (Chofer), Operador (Planta), Administrativo, Gerencia.

## Las tres features mágicas (en orden de prioridad)

1. **Trazabilidad fina** — troquel digital con GPS + firma + foto + timestamp.
2. **Impacto ambiental** — conversión de residuos en adoquines/baldosas (KPI visible).
3. **Reportes mensuales automáticos** — lo que hoy tarda días se genera solo.

## Los ocho dolores documentados

| # | Dolor | Feature que lo cierra |
|---|---|---|
| D1 | Peso/contenido distinto al declarado | Reconciliación peso en planta |
| D2 | Manifiesto se pierde o se moja | Troquel digital |
| D3 | Cliente niega haber entregado | Troquel con firma + GPS |
| D4 | Chofer dice "fui" y no fue | GPS de arrival + completion |
| D5 | Reporte mensual con error | Reportes auto-generados |
| D6 | Auditoría sin documentación | Trazabilidad digital indexada |
| D7 | Residuos incompatibles en camión | Validación de carga por vehículo |
| D8 | Bolsa sin tratar en 24h | Timer + alerta automática |

## Alcance del MVP (Camino A + C)

**Dentro:**
- Auth + 5 roles + permisos Spatie + multi-tenant a nivel Operador.
- CRUD de entidades core (Generator, Sucursal, GeneratorResponsible, Driver, Vehicle, Operator, Plant).
- Hoja de ruta: RouteTemplate + PickupRequest → Route con lock 24h.
- PWA offline-first del Recolector: Pickup + troquel digital + PickupTag (talonario QR).
- Recepción en planta: reconciliación por Pickup con umbrales 5%/15%.
- Facturación contractual: Contract + ContractTariff versionado, Invoice draft.
- Reportes mensuales PDF con 5 secciones funcionales + 2 placeholders.
- Portal del Generador con login, descarga reportes, trazabilidad básica.
- Dashboard Operador con KPIs.

**Fuera del MVP:**
- SIMEL (competidor, no se usa, no se integra).
- AFIP / facturación electrónica oficial.
- Tracking GPS continuo.
- App móvil nativa.
- RAG, computer vision, VRP/OR-Tools.
- Etapas 4 (Tratamiento) y 5 (Disposición final) en detalle.
- Firma digital token AFIP / blockchain.

## Restricciones

- **Stack:** Laravel 12 + Vue 3 + MySQL.
- **Auth:** Sanctum cookie-based + Spatie laravel-permission.
- **Desarrollo:** dev (1 persona) + Claude Code, half-time (~20 hs/sem).
- **Plazo:** sin fecha dura. Target demo Iraola mes 3-4, MVP completo mes 6-7.
- **Infra:** servidor propio Matrice (a confirmar).
- **SLA:** 95% uptime mensual.
- **Retención de datos:** 10 años para entidades regulatorias.
- **Legal:** Ley 25.326 aplica. Inscripción DNPDP antes de deploy productivo.

## Estado del descubrimiento

- **66 decisiones** registradas (D1-D66).
- **33 supuestos** vigentes (S1-S33).
- **59 preguntas** para Pablo (P1-P59).
- **4 bloqueantes** sin responder: P1, P2, P3, P11 (P11 cerrada: SIMEL = competidor).

**No avanzar a Diseñar técnico hasta resolver P1, P2, P3.**
