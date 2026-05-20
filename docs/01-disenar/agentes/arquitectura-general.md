# Arquitectura general — Sistema de agentes SANA V2

> Diseño anticipado. Ningún componente de esta arquitectura se implementa en el MVP.

El sistema de agentes tiene cuatro componentes: un orquestador central y tres subagentes especializados.

---

## Orquestador

- Dueño del estado global de cada lote/pickup
- Coordina los subagentes mediante eventos asincrónicos sobre cola
- Mantiene la state machine del residuo (7 estados — ver `state-machine-residuo.md`)
- No genera documentos ni toma decisiones logísticas: solo coordina
- Actúa como broker central: ningún subagente se comunica directamente con otro

**Decisión de implementación recomendada:** state machine determinística con escalada a LLM solo en casos ambiguos. No LLM puro como orquestador.

**Justificación:** un sistema con implicancias regulatorias necesita transiciones predecibles y auditables. "El modelo decidió" no es respuesta válida ante el OPDS. Los casos que escalan al LLM, los umbrales de confianza y el comportamiento cuando el LLM no puede decidir son zona gris pendiente de formalizar (ver `zonas-grises.md`).

---

## Agente de Trazabilidad

**Responsabilidad:** cadena de custodia del lote desde generación hasta disposición final.

**Procesos cubiertos:**
- P1 — Generación y clasificación
- P3 — Recolección (validación de evidencia)
- P4 — Recepción en planta
- P5 — Tratamiento

**Capacidades:**
- Clasificar residuos por foto (GPT-4o Vision o modelo propio en V3)
- Emitir y vincular QR/RFID
- Registrar eventos de cambio de estado
- Validar consistencia: peso declarado vs pesado, tipo declarado vs detectado
- Detectar y alertar discrepancias

**Restricción crítica:** opera offline-first. Los eventos sin señal se almacenan localmente y se sincronizan después. El agente debe manejar reconciliación con conflictos de secuencia.

---

## Agente de Logística

**Responsabilidad:** que el residuo correcto se recoja en el momento correcto por el vehículo correcto.

**Procesos cubiertos:**
- P2 — Ruteo
- P3 — Recolección (apoyo al chofer)

**Capacidades:**
- Construir rutas VRP (OR-Tools + Google Maps)
- Asignar choferes y reoptimizar dinámicamente
- Tracking GPS real-time
- Predicción de demanda con Prophet

**Outputs:**
- Plan de ruta del día por chofer (app móvil)
- ETA en vivo al portal del cliente

---

## Agente de Reportes Regulatorios

**Responsabilidad:** traducir la realidad operativa en documentación regulatoria válida.

**Procesos cubiertos:**
- P6 — Documentación y compliance

**Capacidades:**
- Generar manifiestos automáticamente
- Generar certificados de tratamiento
- Producir reportes para el OPDS
- Mantener semáforo de compliance
- Detectar cambios regulatorios via RAG sobre Ley 24.051 y normativas provinciales

**Restricción crítica:** NUNCA inventa datos. Si falta información, la solicita al orquestador. No completa con datos plausibles bajo ninguna circunstancia.

---

## Cuatro reglas inmutables del sistema

1. Ningún subagente se comunica directamente con otro — todo fluye a través del orquestador
2. Solo el orquestador avanza el estado del lote — los subagentes validan y emiten eventos
3. El Agente de Reportes nunca completa información faltante con datos plausibles
4. Todos los eventos son asincrónicos sobre cola — el orquestador actúa como broker central

---

## Nota sobre stack de V2

Los agentes probablemente requieran Python como segundo runtime (acceso al ecosistema de LangChain, OR-Tools, Prophet) o bien llamadas directas a APIs de OpenAI/Anthropic desde PHP. La decisión de stack de agentes se toma al iniciar V2, no ahora. Lo que el MVP garantiza es que los límites de módulo en Laravel faciliten la extracción sin reescritura (ver `zonas-grises.md` ítem 4).
