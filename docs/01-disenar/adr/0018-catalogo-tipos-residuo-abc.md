# ADR-0018: Catálogo interno de tipos de residuo — A/B/C canónico, mapeo jurisdiccional diferido

- **Estado:** Aceptada
- **Fecha:** 2026-06-01
- **Decisores:** Gastón (dev senior) + IA arquitecto (sesión T02-C / catálogo)

## Contexto

`ResidueTypeSeeder` (T02-C) puebla el catálogo global `residue_types` (read-only en
SANA-1, sin `operator_id`). La spec no enumera filas: `tasks.md` (T02-C) dice solo
"A, B, C + categorías patogénicas" y `data-model.md` §7 usa A/B/C como ejemplos de
columna, no como lista cerrada.

Ambigüedad regulatoria registrada en Descubrir:
- **S5** (vigente): vertical inicial patogénicos; clasificación Tipo A/B/C (Buenos
  Aires) **o** 6 categorías (CABA). No I1/I2/I3.
- **P4** (abierta, owner Pablo): qué verticales/jurisdicciones entran al MVP.
- Glosario: catálogo interno SANA = código A/B/C, con tabla `ResidueTypeMapping` a
  códigos oficiales por jurisdicción (Bs As A/B/C, CABA 6 categorías, Ley 24.051
  códigos Y). `residue_type_mappings` queda **fuera** de SANA-1.

## Decisión

El catálogo interno canónico de SANA-1 es **Tipo A / B / C** (Buenos Aires). La
traducción a códigos oficiales por jurisdicción (CABA 6-cat, Ley 24.051 códigos Y)
se difiere a `residue_type_mappings`, fuera de alcance de SANA-1.
`ResidueTypeSeeder` siembra exactamente **3 filas (A, B, C)**, idempotente por `code`.

Binding de presentación (no regulatorio): A→green, B→red, C→yellow; `hazard_class`
= null en las 3 (sin fuente en spec; su contenido es territorio de mapeo, diferido).

## Consecuencias

- T02-C cierra sin esperar a Pablo. T02 al 100%.
- **P4 sigue ABIERTA** con Pablo. Esta decisión NO la cierra: fija solo la
  representación interna, que la capa de mapeo desacopla del alcance jurisdiccional.
- Reversibilidad: si Pablo define CABA 6-cat como alcance, no se reescribe el
  catálogo interno; se agrega `residue_type_mappings` (ya previsto fuera de SANA-1).
  Riesgo de rework sobre A/B/C interno: bajo.
- Riesgo asumido y nombrado: si el negocio exigiera las 6 categorías CABA como
  catálogo **interno** (no como mapeo), habría rework en los N:N de Vehicle/Plant.
  Probabilidad baja según glosario; se acepta.

## Alternativas descartadas

- Sembrar 6 categorías CABA como catálogo interno: contradice el glosario y acopla
  el interno a una jurisdicción.
- Bloquear T02-C hasta cerrar P4: innecesario; la capa de mapeo desacopla.

## Referencias

- S5 (supuesto vigente), P4 (pregunta abierta, owner Pablo) — docs/00-descubrir/.
- data-model.md §7 (tabla `residue_types`, read-only, sin `operator_id`).
- ADR-0015 (auditoría owen-it; `ResidueType` audita con tag = id propio).
- Seeder `database/seeders/ResidueTypeSeeder.php` (T02-C, commit 2af5088).
