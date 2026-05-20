# ADR-0005: Relación de SANA con SIMEL

- **Estado:** Propuesta — depende de respuesta a P11
- **Fecha:** 2026-05-16
- **Decisores:** PM + Tech Lead + Pablo (sponsor)

## Contexto

SIMEL (Sistema de Manifiesto en Línea) es el sistema oficial del gobierno argentino operado por la Dirección de Residuos Peligrosos. Cubre el ciclo completo del manifiesto electrónico:

- Registro de Generador, Transportista, Operador (con CAA vigente).
- Creación del manifiesto (Simple, Múltiple, SLOP).
- Aprobación tripartita.
- Asignación de vehículo de la flota del Transportista.
- Recepción en planta con peso real.
- Cierre con tratamiento aplicado.

**Cualquier sistema que SANA construya convive con SIMEL**, en una de tres formas. La decisión no es técnica primaria: es estratégica. Pero define todo el modelo de datos del sistema. Hasta no resolverla, el modelo es provisorio.

Supuesto crítico relacionado: S10. Pregunta bloqueante: P11.

## Opciones consideradas

### A — Reemplazar a SIMEL

SANA es la herramienta oficial. El cliente lobby-ea con el gobierno para que SIMEL sea reemplazado por SANA (o que SANA se integre como reemplazo).

- **Pros:** producto con propuesta de valor enorme. Trazabilidad fina, UX moderna, IA.
- **Contras:** riesgo regulatorio gigante (sistema oficial reemplazado por privado). Tiempo legal y político fuera del control técnico. **Imposible en plazo MVP de 2 meses.**

### B — Complementar a SIMEL (integrar)

SANA es la capa operativa diaria del Operador. Cuando hay que oficializar, SANA emite manifiestos en formato SIMEL o sincroniza con SIMEL.

- **Pros:** producto con valor inmediato. El cliente sigue cumpliendo regulación, pero opera mejor el día a día. Posicionamiento defendible (no compite con el gobierno, lo complementa).
- **Contras:** depende de cómo SIMEL exponga su data. Si no hay API oficial, integración por scraping (frágil) o carga manual doble (sin valor). Hay que investigar técnicamente qué expone SIMEL antes de comprometer feature.

### C — Ignorar a SIMEL

SANA es solo herramienta interna del Operador. Los manifiestos oficiales se siguen cargando manualmente en SIMEL por el Administrativo. SANA optimiza la operativa interna (rutas, tracking de choferes, control de inventario, dashboards de gerencia, reportes mensuales para Generadores).

- **Pros:** sin dependencia técnica externa. Scope acotado y entregable en MVP. Ofrece valor inmediato sin tocar regulación.
- **Contras:** doble carga (en SANA y en SIMEL). El Administrativo va a odiar el producto si la doble carga no se justifica con beneficio claro. Sin integración futura, el techo de valor del producto es bajo.

### D — Híbrida (B + plan progresivo)

MVP en C (interno) con modelo de datos alineable a SIMEL. Si después se confirma vía con SIMEL (oficial o scraping), se integra en fase 2.

- **Pros:** entregable en plazo MVP. No descarta el upside futuro. Permite arrancar sin esperar definición regulatoria/política.
- **Contras:** requiere disciplina en el modelo de datos para no divergir. Si el cliente espera integración SIMEL ya en el MVP, los va a decepcionar.

## Decisión

**Opción D — Híbrida**: arrancar como **C (interno)** con el modelo de datos **alineado a SIMEL** (mismos estados del manifiesto, mismos tipos, mismas entidades del flujo).

Esto significa concretamente:

- Las entidades del modelo (Generador, Sucursal, Transportista, Vehículo, Operador, Planta, Manifiesto, ManifestItem, CAA) replican la estructura SIMEL.
- Los estados del Manifiesto en SANA son los mismos que en SIMEL (Pendiente → Aceptado → Asignado → En Camino → Recibido → Cerrado).
- Los tipos de Manifiesto en SANA son los mismos (Simple, Múltiple; SLOP fuera de MVP).
- Las reglas de validación replican SIMEL: bloqueo si CAA vencido, peso estimado vs real, aprobación tripartita.
- **El MVP no integra técnicamente con SIMEL.** No hay API call, no hay scraping, no hay sincronización.

**Esta decisión es Propuesta hasta que Pablo confirme P11.** Si confirma A o C puro, este ADR se revisa.

## Consecuencias

- El modelo de datos puede mudarse a "integrar con SIMEL" en fase 2 sin refactor mayor (eso es el punto).
- El equipo no implementa scraping ni connectors a SIMEL en MVP — feature explícitamente diferida.
- El UX y los reportes de SANA pueden mostrar el formato SIMEL como output, pero el cliente sigue subiéndolo a SIMEL manualmente. El producto se vende por la operativa interna, no por la sincronización oficial.
- El Administrativo tiene doble carga (SANA + SIMEL). **El MVP no soluciona eso; lo asume como costo conocido y lo posiciona como roadmap.**
- La conversación con el cliente debe explicitar esta limitación. Si Pablo dice "el Administrativo no va a aceptar doble carga", la decisión cambia y este ADR pasa a Rechazada con opción B explícita.

## Referencias

- Skill `auth-sanctum-spatie` (no afectada).
- Glosario: SIMEL, CAA, Manifiesto, Vehículo, Sucursal.
- Supuesto S10 (crítico).
- Pregunta abierta P11 (bloqueante).
- Riesgo R9 (top 3).
- Manual de usuario SIMEL relevado del Miro frame "SIMEL".
