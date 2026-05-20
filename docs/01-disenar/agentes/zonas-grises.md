# Zonas grises — Decisiones pendientes para V2

Estas 5 decisiones deben resolverse antes de implementar V2. No bloquean el MVP.

---

## 1. Handoff doble en P3 (Recolección en campo) — Prioridad ALTA

Un evento físico (chofer completa recolección) genera hechos para dos agentes. El orquestador emite RECOL_COMPLETADA a Logística y LOTE_TRANSFERIDO a Trazabilidad en paralelo.

**Pendiente:**
- ¿Cuánto tiempo espera el orquestador si solo llega uno de los dos eventos?
- ¿Qué pasa si el segundo no llega nunca (chofer offline indefinidamente)?
- ¿Cómo se manejan eventos fuera de orden (LOTE_TRANSFERIDO llega antes que RECOL_COMPLETADA)?
- ¿Quién tiene autoridad para resolver el estado manualmente si la política automática falla?

---

## 2. Arquitectura del orquestador — Prioridad ALTA

La recomendación de ADR-0009 es una state machine determinística con escalada a LLM en casos ambiguos.

**Pendiente:**
- ¿Qué casos escalan al LLM? ¿Hay una lista exhaustiva o un umbral de confianza?
- ¿Qué umbrales de confianza se usan para decidir cuándo escalar?
- ¿Qué pasa cuando el LLM tampoco puede decidir (baja confianza en la respuesta del modelo)?
- ¿Se loguea la decisión del LLM para auditoría regulatoria?

---

## 3. Actualización del corpus regulatorio — Prioridad ALTA

El Agente de Reportes usa RAG sobre Ley 24.051 y normativas provinciales.

**Pendiente:**
- ¿Quién actualiza el corpus cuando cambia la normativa?
- ¿Con qué frecuencia se revisa el corpus (mensual, trimestral, ante cambio publicado)?
- ¿Cómo se valida que una actualización del corpus no degrada respuestas existentes (regression)?
- ¿Quién es el responsable operativo de este proceso?

---

## 4. Stack de los subagentes — Prioridad MEDIA

Los tres subagentes requieren capacidades que tienen distinto fit según el lenguaje.

| Lenguaje | Ventaja | Desventaja |
|---|---|---|
| PHP | Sin segundo runtime | Ecosistema de IA limitado |
| Python | LangChain, OR-Tools, Prophet nativos | Segundo runtime, nuevo CI/CD, competencias del equipo |
| Node.js | BullMQ nativo | Ecosistema de IA menos maduro que Python |

**Pendiente:** la decisión impacta infraestructura, CI/CD y contrataciones. Se toma al iniciar V2.

---

## 5. Facturación sin agente definido — Prioridad MEDIA

P7 (Facturación) no tiene agente asignado en el diseño actual.

**Tres opciones:**
1. Cuarto subagente dedicado a Facturación
2. Capacidad adicional del Agente de Reportes
3. Servicio clásico no agéntico (recomendado: Facturación en el MVP es un proceso determinístico sin necesidad de IA)

**Pendiente:** definir antes de iniciar V2. La opción 3 es la más simple y la más alineada con el alcance actual del Agente de Reportes.
