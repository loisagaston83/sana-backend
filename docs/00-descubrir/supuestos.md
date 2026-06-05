# Supuestos

Afirmaciones que el equipo da por ciertas para avanzar, sin confirmación formal del cliente. Estado: `Vigente` | `Confirmado` | `Refutado`.

| ID | Enunciado | Fuente | Impacto si falla | Estado | Crítico |
|---|---|---|---|---|---|
| S1 | El cliente es Matrice/SANA como joint venture; el decisor es Pablo | R1, R4 | Scope creep sin contrato que lo proteja | Vigente | Sí |
| S2 | El primer entregable es un MVP demo-able, no plataforma productiva | R4 parte 2 | Si esperan plataforma productiva, lo entregado es insuficiente | Vigente | Sí |
| S3 | Stack: Laravel 12 + Vue 3 + MySQL (no el stack del PDF) | Decisión D1 | Si exigen stack del PDF, equipo y costos cambian | Vigente | No |
| S4 | Auth: Sanctum cookie-based + Spatie laravel-permission | Decisiones D2, D3, D6 | — | Vigente | No |
| S5 | Vertical inicial: patogénicos. Clasificación: Tipo A/B/C (Bs As) o 6 categorías (CABA). No I1/I2/I3. | PDF + Miro LEYES | Si cambia vertical, prioridades cambian | Vigente | No |
| S6 | Modelo central: Generador → Pickup → Recepción → Tratamiento → Disposición | PDF, R1-R4, SIMEL | Bajo. Confirmado por todas las fuentes. | Confirmado | No |
| S7 | Multi-tenant a nivel Operador. Posible multi-nivel si Generador también tiene login. | PDF, Miro DIAGRAMA | Si se requiere multi-nivel, modelo de permisos se complejiza | Vigente | No |
| S8 | Sin plazo cliente-impuesto duro; urgencia interna por Posadas e Iraola | R4 parte 2 | Si hay fecha contractual no comunicada, plan inválido | Vigente | Sí |
| S9 | Catálogo de roles: Generador, Recolector, Operador, Administrativo, Gerencia (5 roles) | Miro DIAGRAMA | Si hay más roles, ajustar seeders | Vigente | No |
| S10 | SANA NO se integra con SIMEL. SIMEL es competidor, no se usa. | Confirmado por cliente | — | Confirmado | Sí |
| S11 | Caso elegido para primer prototipo: Hoja de Ruta — Vista Transportista | Miro PROTOTIPO v1 | Si se pide otro caso primero, replanificar | Vigente | No |
| S12 | Entidades regulatorias clave a trackear: CAA, Vehículos habilitados, Sucursales del Generador | Miro SIMEL | Si se simplifica, reducir alcance | Vigente | No |
| S13 | El resto del sistema (Admin, Operador, Gerencia, Generador) es online-only | Decisión D8 | Si planta también necesita offline, sumar esfuerzo | Vigente | No |
| S14 | PWA del Recolector se instala desde navegador, no App Store ni Play Store | Decisión D8 | Si cliente exige app nativa, +3-4 semanas | Vigente | No |
| S15 | Agenda fija de recolección con bajo demanda complementaria (~70/30) | R1-R4 | Si proporción está invertida, UX Admin necesita ajustes | Vigente | No |
| S16 | Ruta típica entre 5 y 20 paradas, promedio ~15 | Estimación propia | Si hay rutas de 50+, agregar búsqueda/filtros en PWA | Vigente | No |
| S17 | Cada chofer hace una sola ruta por día | Asumido | Si hay turnos, sumar campo sequence_number a Route | Vigente | No |
| S18 | El Operador tiene balanzas portátiles en sus vehículos | Proceso AS-IS | Si no hay balanzas, eliminar campo peso del Pickup | Vigente | No |
| S19 | Jornadas del chofer son intra-día (no cruzan medianoche) | Proceso AS-IS | Si cruzan medianoche, complejizar regla de 24h | Vigente | No |
| S20 | Las jurisdicciones donde opera SANA permiten transporte mixto A+B+C en el mismo viaje | Estimación propia | Si hay restricciones, agregar validación al armar Route | Vigente | No |
| S21 | Cada Operador imprime sus propios talonarios y los distribuye internamente | Decisión D30 | Si se centraliza emisión, agregar módulo de gestión de talonarios | Vigente | No |
| S22 | El MVP modela tratamiento como estado del lote (in_treatment, treated) sin parámetros físicos | Zona gris Etapa 4 | Si regulación exige parámetros, sumar TreatmentRecord | Vigente | No |
| S23 | El MVP modela disposición final como evento de cierre con tipo y cantidad | Zona gris Etapa 5 | Si entra proceso productivo de adoquines, es módulo nuevo | Vigente | No |
| S24 | Un Generador tiene un solo Contract activo por vez con el mismo Operador | Estimación propia | Si hay contratos paralelos, modelo más complejo | Vigente | No |
| S25 | Contratos tienen ajustes por inflación periódicos (típico AR) | Contexto AR | Si contratos son fijos, simplificar versionado de tarifas | Vigente | No |
| S26 | Una sola plantilla de reporte por Operador, sin variantes por Generador | Decisión D37 | Si cliente pide customización, sumar editor de plantillas | Vigente | No |
| S27 | Solo CUIT + razón social + estado son obligatorios para crear un Generador | Decisión D42 | — | Vigente | No |
| S28 | La planta destino de la Route se elige al planificar; no hay re-routing durante el día | Decisión D50 | Si el chofer puede cambiar destino, agregar flujo de excepción | Vigente | No |
| S29 | El PDF del troquel se firma con hash SHA-256 + timestamp del servidor (no AFIP/blockchain) | Decisión D57 | Si regulación exige firma digital oficial, +4-6 semanas | Vigente | No |
| S30 | Sin fechas contractuales duras comprometidas al día de hoy | Ronda 4 | Si aparece fecha, plan se ajusta inmediatamente | Vigente | Sí |
| S31 | Claude Code tiene acceso al repo completo en cada sesión; CLAUDE.md + skills se cargan al inicio | Modelo de desarrollo | Sin esto, multiplicador IA cae significativamente | Vigente | Sí |
| S32 | Cobertura de tests automáticos alta; todo endpoint que cambia estado tiene test feature obligatorio | Decisión D64 | Sin QA externo, tests son la única red de seguridad | Vigente | Sí |
| S33 | Sistema se hostea en servidor propio de Matrice en Argentina | Ronda 4 | Si cambia a cloud externo, ajustar CI/CD y variables de entorno | Vigente | No |
| S34 | El Admin asigna chofer y vehículo a la Route manualmente; el sistema no sugiere ni optimiza la asignación en el MVP | P25 (diferida) | Si se espera asignación automática/optimización, sumar motor de sugerencia | Vigente | No |
| S35 | Las RouteTemplate tienen recurrencia semanal (días fijos de la semana); no se modela quincenal ni mensual en el MVP | P21 (diferida) | Si hay quincenal/mensual, extender el parser de `recurrence` | Vigente | No |
| S36 | Los tipos de residuo esperados por parada se derivan de los `residue_types` habilitados de la **Sucursal** (decisión P60 / Opción A). SANA-3 valida sólo vehículo↔planta; el pivote `sucursal_residue_type` se modela antes de SANA-4 | Decisión P60 (2026-06-04) | Si el dato real no vive a nivel Sucursal (p. ej. varía por contrato Generador-Operador), revisar el modelo antes de SANA-4 | Confirmado | No |
| S37 | Una PickupRequest sólo puede editarse o eliminarse mientras está `pending`; una vez `assigned` o `cancelled` es inmutable. "Eliminar" es soft-delete (no cancelación) | Pedido front SolicitudesView (2026-06-05) | Si el negocio quiere editar/borrar en cualquier estado, relajar el guard de transición | Vigente | No |

## Supuestos críticos vigentes

S1, S2, S8, S30, S31, S32. Estos deben resolverse antes o durante la fase Diseñar.

## Historial

- 2026-05-15: S1-S8 (triage inicial).
- 2026-05-16: S9-S29 (Miro + Lovable + Rondas 1-3).
- 2026-05-19: S30-S33 (Ronda 4 — Restricciones).
- 2026-06-04: S34-S35 (diseño SANA-3 — supuestos provisorios por P25/P21 diferidas).
- 2026-06-04: S36 (implementación SANA-3 — tipos de residuo esperados por parada diferidos, P60).
