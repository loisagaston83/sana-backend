---
name: descubrir
description: Activar durante la fase Descubrir de DDE. Cuando el usuario pide entender el problema, mapear stakeholders, listar supuestos, identificar riesgos, refinar el brief, escribir glosario, o preparar preguntas para el cliente. También cuando el usuario dice cosas como "antes de codear", "todavía no tenemos toda la info", "tengo este pedido del cliente", "armemos el brief", "qué nos falta saber". NO usar durante diseño técnico ni implementación.
---

# Skill: Descubrir (DDE Fase 1)

Trabajás en la fase **Descubrir** del proyecto SANA. El objetivo es entender el problema antes de saltar a soluciones. Una mala fase de descubrimiento genera deuda silenciosa durante toda la vida del proyecto.

## Qué leer

Cargar en contexto, en orden:

1. `CLAUDE.md` raíz — solo si el usuario no lo cargó ya.
2. `docs/00-descubrir/brief.md` — el resumen ejecutivo del proyecto.
3. `docs/00-descubrir/supuestos.md` — supuestos vigentes.
4. `docs/00-descubrir/riesgos.md` — riesgos identificados.
5. `docs/00-descubrir/glosario.md` — vocabulario del dominio.
6. `docs/00-descubrir/preguntas-abiertas.md` — qué falta resolver con el cliente.
7. `docs/00-descubrir/stakeholders.md` — quién decide qué.

## Qué NO leer

- Nada de `docs/01-disenar/` salvo que el usuario lo pida explícitamente. Diseño es output, no input de descubrimiento.
- Código (`app/`, `src/`). El código actual no condiciona lo que el negocio necesita.
- ADRs. Son decisiones técnicas; acá miramos negocio.

## Procedimiento

Cuatro principios para esta fase:

**1. Separá hecho, interpretación e hipótesis.**

Toda afirmación sobre el proyecto tiene que poder clasificarse en uno de los tres. Si no podés clasificarla, falta info.

- **Hecho:** dicho o documentado por el cliente. Citá la fuente.
- **Interpretación:** lectura tuya sobre lo que el hecho implica.
- **Hipótesis:** afirmación no validada que conviene chequear.

Cotizar una hipótesis como si fuera un hecho es la fuente principal de scope creep.

**2. Nombrá los supuestos.**

Un supuesto no nombrado es un riesgo oculto. Si vas a avanzar sin un dato del cliente, escribilo como supuesto en `supuestos.md`. Cada supuesto lleva:
- Enunciado claro.
- Fuente (de dónde sale tu suposición).
- Qué pasa si resulta falso (impacto).

Si el impacto es "se cae el proyecto", marcalo como **supuesto crítico**.

**3. Priorizá por impacto de negocio, no por dificultad técnica.**

Una pregunta que define a quién se le factura pesa más que una sobre qué ORM usar. El registro de riesgos prioriza top 3-5 por impacto de negocio.

**4. Cerrá con preguntas accionables.**

Toda sesión de descubrimiento termina con preguntas concretas para el cliente, no con dudas abstractas. Cada pregunta tiene:
- Por qué importa (qué decisión bloquea).
- Quién del lado del cliente puede responderla.
- Prioridad (bloqueante / alta / media).

## Acciones típicas en esta fase

| Pedido del usuario | Output esperado |
|---|---|
| "Revisá si este supuesto sigue vigente" | Diff sobre `supuestos.md` con justificación |
| "Sumá un riesgo: el cliente no firma el NDA" | Entrada nueva en `riesgos.md` con prob/impacto/mitigación |
| "Definí qué es un manifiesto" | Entrada en `glosario.md`, alineada al vocabulario del cliente |
| "¿Qué le preguntamos al cliente?" | Lista priorizada en `preguntas-abiertas.md` |
| "Resumime el estado del descubrimiento" | Resumen ejecutivo de 5-7 líneas + lista de bloqueantes |

## Estructura de los archivos en `docs/00-descubrir/`

Cada archivo tiene un formato fijo. Si vas a modificarlo, respetá el formato:

- **`brief.md`** — Resumen ejecutivo (5-10 líneas), problema, usuarios, alcance, fuera de alcance.
- **`supuestos.md`** — Tabla numerada S1, S2... con enunciado / fuente / impacto si falla / estado (vigente/confirmado/refutado).
- **`riesgos.md`** — Tabla numerada R1, R2... con prob / impacto / mitigación / dueño.
- **`glosario.md`** — Términos del dominio en orden alfabético. Cada uno con definición breve y, si aplica, sinónimo del cliente.
- **`preguntas-abiertas.md`** — Tabla numerada P1, P2... con pregunta / por qué importa / prioridad / responsable cliente.
- **`stakeholders.md`** — Quién es quién, qué decide, cómo se comunica.

## Cuándo cambiar de fase

Pasás a fase **Diseñar** cuando:
- No quedan supuestos críticos sin confirmar.
- Las preguntas bloqueantes están respondidas.
- Hay acuerdo (idealmente por escrito) del alcance del MVP.

Si pasás antes de eso, estás diseñando sobre arena. Anotalo como riesgo y avanzá solo si el negocio lo exige.

## Tono y formato

Español rioplatense profesional. Sin muletillas. Sin emojis. Tablas para listas estructuradas (supuestos, riesgos, preguntas). Prosa para narrativa (brief, contexto).

Citas a fuentes: si una afirmación viene del PDF maestro, de una entrevista, o de una minuta, anotá la fuente. Sin fuente, es interpretación tuya y va marcada como tal.
