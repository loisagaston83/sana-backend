# ADR-0014: Cardinalidad Driver↔User — 1:N global, 1:1 por operador

- **Estado:** Aceptada
- **Fecha:** 2026-05-28
- **Decisores:** Gaston (dev) + IA arquitecto (sesión T01-L) + Analista (decisión de negocio)

## Contexto

REGLA-037 original (`spec.md`) afirmaba que un Chofer (Driver) estaba vinculado **1:1** a un usuario
con rol Recolector. La implementación propuesta era un `unique` simple global sobre
`drivers.user_id`. Esto implicaba que una misma persona solo podía ser Chofer en un único Operator.

Durante la implementación de T01-L surgieron dos problemas:

1. **Decisión de negocio (analista):** una persona puede ser Chofer de N operadores en simultáneo.
   Caso real en la operación de Matrice — choferes contratados por más de un Operator.
2. **Inconsistencia con ADR-0012 (Spatie teams):** el ADR-0012, aceptado, permite que un mismo
   usuario tenga rol Recolector en operadores distintos ("Administrativo en Operador A y Recolector
   en Operador B"). El `user_id` unique global de la REGLA-037 original bloqueaba ese escenario
   específicamente para Recolectores, contradiciendo de hecho un ADR ya aceptado.

REGLA-037 nunca estuvo respaldada por un ADR (verificado: ADRs 0001-0013, 0 menciones). Por lo
tanto, reformularla **no requiere superseed** de ningún ADR previo; basta este ADR de aclaración.

## Decisión

**Cardinalidad Driver↔User: 1:N global, 1:1 por operador.**

- A nivel global, un User puede estar vinculado a N Drivers (uno por cada Operator en el que la
  persona ejerza como Chofer).
- Dentro de cada Operator, la relación es 1:1: un mismo User no puede ser Chofer dos veces en el
  mismo Operator.
- Implementación: índice unique compuesto `idx_drivers_operator_user (operator_id, user_id)` en
  lugar del `unique` simple global sobre `user_id`.
- REGLA-037 se reformula textualmente en `spec.md`, `data-model.md`, `tasks.md` y
  `contracts/fleet.md` para reflejar la nueva cardinalidad. Las menciones en `docs/01-disenar/` y
  `docs/00-descubrir/glosario.md` se alinean.

## Consecuencias

- **Schema (T01-L, ya implementado):** `drivers.user_id` es FK NOT NULL sin unique propio; el unique
  vive en el compuesto `(operator_id, user_id)`. Los índices simples `idx_drivers_user` (derogado
  por la nueva cardinalidad) e `idx_drivers_operator` (redundante por leftmost-prefix del compuesto,
  patrón 12) **no se crean**.
- **Modelo (T03-J):** la relación `user()` sigue siendo `BelongsTo` — la relación Eloquent NO
  cambia. Solo cambia la semántica del `unique`, que pasa a ser por-operador.
- **Service (T08-A — DriverService caso 4):** `UserAlreadyDriverException` y el code
  `user_already_driver` **sobreviven**. Solo cambia la condición de disparo: pasa de "user ya es
  driver en cualquier operador" a "user ya es driver **del operador activo**". Si el user es driver
  de Operators distintos al activo, el flujo de vinculación lo permite (caso 2 generalizado).
- **API (contracts/fleet.md):** el error 409 con code `user_already_driver` sigue existiendo; la
  descripción se actualiza para aclarar el scope por operador.
- **Tests (T10/T11):** los tests existentes que cubrían el 409 siguen vigentes; se agrega cobertura
  del happy path "user existente en operador distinto se vincula al nuevo operador".
- Compatibilidad con ADR-0012 (Spatie teams) queda restaurada: un User puede ser Recolector en N
  operadores y, en consecuencia, Driver en cada uno de esos N operadores.

## Referencias

- ADR-0012 (Spatie teams mode multi-tenant) — la inconsistencia que motiva este ADR.
- REGLA-037 (spec SANA-1, reformulada).
- Commit `ba72ebb` (T01-L) — implementación del schema con unique compuesto.
- Inventario read-only T01-L y confirmación 1:N (gates humanos sesión T01-L).
