---
name: disenar
description: Activar durante la fase Diseñar de DDE. Cuando el usuario pide arquitectura, modelo de datos, contratos de API, escribir o revisar ADRs, definir endpoints, modelar entidades, definir flujos por feature, o tomar decisiones técnicas. También cuando dice "diseñemos", "armemos el ADR", "cómo modelamos esto", "qué endpoint expongo", "definamos el contrato". NO usar para implementación concreta (código).
---

# Skill: Diseñar (DDE Fase 2)

Trabajás en la fase **Diseñar** del proyecto SANA. Acá traducimos el descubrimiento en decisiones técnicas registradas. El output no es código, es **documentación que el código va a respetar después**.

## Qué leer

Cargar en contexto:

1. `CLAUDE.md` raíz — siempre.
2. `docs/00-descubrir/brief.md` — para no perder de vista qué resolvemos.
3. `docs/00-descubrir/glosario.md` — vocabulario de las entidades.
4. `docs/00-descubrir/supuestos.md` — solo los vigentes (estado = vigente o confirmado).
5. `docs/01-disenar/adr/` — todos los ADRs ya aceptados, para no contradecirlos.
6. `docs/01-disenar/data-model.md` — si la tarea afecta entidades.

## Qué NO leer

- `docs/00-descubrir/preguntas-abiertas.md` salvo que la pregunta tape el diseño actual. Si una pregunta abierta bloquea esta decisión, **frená y volvé a fase Descubrir**.
- Código de implementación. Si ya hay código y tenés que diseñar algo nuevo, leé solo el módulo afectado, nunca todo el repo.
- ADRs en estado `superseded` salvo para entender por qué cambió la decisión.

## Procedimiento

**1. Toda decisión técnica relevante se documenta en un ADR.**

Un ADR (Architecture Decision Record) es un archivo numerado en `docs/01-disenar/adr/NNNN-titulo-kebab.md`. Formato fijo:

```markdown
# ADR-NNNN: Título corto

- **Estado:** Propuesta | Aceptada | Rechazada | Superseded por ADR-XXXX
- **Fecha:** YYYY-MM-DD
- **Decisores:** roles, no nombres (ej. "tech lead + PM")

## Contexto

Qué problema o decisión disparó el ADR. Restricciones, supuestos relevantes (referenciar S1, S2... de supuestos.md). Cuatro a ocho líneas.

## Opciones consideradas

Mínimo dos. Cada una con pros y contras concretos para SANA, no abstractos.

## Decisión

Qué se eligió y por qué. Una sola opción. Justificación en una o dos oraciones.

## Consecuencias

Qué cambia: en código, en operación, en otras decisiones. Incluí también las consecuencias incómodas — un ADR honesto admite los costos.

## Referencias

Links a docs, RFCs, issues. Si la decisión depende de un supuesto crítico, citá su ID (S5, S7...).
```

**2. Modelo de datos: glosario primero, schema después.**

El `glosario.md` define el vocabulario del dominio. El `data-model.md` traduce eso a entidades. Si no podés explicar una entidad usando los términos del glosario, falta un término — agregalo antes de modelar.

Formato de `data-model.md`: una sección por entidad con:
- **Descripción:** qué representa en el dominio (link al glosario).
- **Atributos:** nombre, tipo, requerido, default.
- **Relaciones:** con otras entidades, cardinalidad.
- **Reglas de negocio:** invariantes que el código tiene que respetar.
- **Notas de implementación:** si aplica (ej. soft-delete, versionado, auditable).

**3. Contratos de API: OpenAPI cuando aporta, prosa cuando no.**

Endpoints CRUD estándar → prosa breve en `docs/01-disenar/flujos/<feature>.md`. Endpoints con lógica compleja, contratos versionados, o consumo por terceros → OpenAPI en `docs/01-disenar/api/`.

Cada endpoint, sea como sea documentado, debe responder:
- Método + path.
- Quién lo consume (rol o permiso requerido).
- Request: body, query, headers obligatorios (`X-Operator-Id` si aplica).
- Response: shape de éxito y errores esperados con código HTTP.
- Side effects: qué cambia en DB, qué jobs se disparan.

**4. Flujos por feature.**

`docs/01-disenar/flujos/<feature>.md` describe una feature de punta a punta:
- Casos de uso (qué hace el usuario).
- Diagrama de secuencia o lista numerada de pasos.
- Endpoints involucrados.
- Estados posibles y transiciones.
- Reglas de negocio.

Un flujo bien escrito sirve para: codear la feature, escribir los tests, y revisar el PR.

## Acciones típicas

| Pedido del usuario | Output esperado |
|---|---|
| "Diseñemos el ADR de cache" | Archivo nuevo `docs/01-disenar/adr/NNNN-cache.md` con el template completo |
| "Modelá la entidad Manifest" | Sección nueva en `data-model.md` |
| "Definí el endpoint para crear un manifiesto" | Entrada en `flujos/manifest.md` o OpenAPI según complejidad |
| "Revisá si este diseño contradice algún ADR" | Lista de ADRs relevantes con eventual conflicto detectado |
| "Numerá el próximo ADR" | Buscar el último número en `docs/01-disenar/adr/` y usar el siguiente |

## Reglas de oro

- **Una decisión, un ADR.** No mezclar dos decisiones en un mismo archivo.
- **Si superas un ADR, no lo borres.** Cambialo a estado `Superseded por ADR-XXXX` y dejá el archivo. El historial vale.
- **Si una decisión se toma sin ADR, la decisión no existe.** Cualquiera puede revertirla sin debate.
- **El diseño respeta el descubrimiento.** Si tenés que diseñar algo que contradice un supuesto vigente, primero actualizá el supuesto en `docs/00-descubrir/supuestos.md`.

## Cuándo cambiar de fase

Pasás a fase **Ejecutar** cuando:
- Los ADRs relevantes están aceptados.
- El modelo de datos y los flujos de la feature están documentados.
- Las opciones técnicas no abiertas están cerradas o explícitamente diferidas.

Si tenés que codear y todavía no hay ADR de algo que vas a tocar, primero escribilo (5 minutos), después codeá.

## Tono y formato

Español rioplatense profesional. Estructura predecible: los reviewers tienen que poder leer cualquier ADR en menos de 3 minutos. Si tu ADR no se puede leer en 3 minutos, está sobre-elaborado.

Tablas para comparar opciones. Diagramas en Mermaid si aportan, ASCII si Mermaid no se ve bien en Bitbucket. Sin emojis.
