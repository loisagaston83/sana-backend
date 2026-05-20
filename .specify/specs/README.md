# Specs de features — SANA Backend

Cada directorio acá corresponde a una feature del MoSCoW (`docs/01-disenar/moscow.md`).

## Orden de implementación sugerido

| # | Feature | Ticket Jira | Bloqueante para... |
|---|---|---|---|
| 001 | Auth + multi-tenant + CRUDs base | SANA-1 | Todo lo demás |
| 002 | Entidades core (Generator, Driver, Vehicle, Plant) | SANA-2 | 003, 004, 006 |
| 003 | Planificación de rutas (RouteTemplate, Route, PickupRequest) | SANA-3 | 004 |
| 004 | PWA Recolector — Pickup con troquel digital | SANA-4 | 005, 006, 007 |
| 005 | Recepción en planta (Reception, reconciliación) | SANA-5 | 007 |
| 006 | Facturación contractual (Contract, ContractTariff, Invoice) | SANA-6 | 007 |
| 007 | Reportes mensuales PDF + portal del Generador | SANA-7 | — |

## Cómo arrancar una feature

1. Leer el flujo correspondiente en `docs/01-disenar/flujos/<feature>.md` si existe.
2. Leer las entidades relevantes en `docs/01-disenar/data-model.md`.
3. Leer los ADRs que aplican en `docs/01-disenar/adr/`.
4. Correr `/speckit-specify` para crear el `spec.md` de la feature.
5. Opcionalmente `/speckit-clarify` si hay ambigüedad.
6. Correr `/speckit-plan` para crear el `plan.md`.
7. Correr `/speckit-tasks` para crear el `tasks.md`.
8. Correr `/speckit-implement` para ejecutar.

## Lo que va en cada directorio de spec

```
<NNN>-<feature>/
├── spec.md           ← qué hace la feature (generado por /speckit-specify)
├── plan.md           ← cómo se implementa (generado por /speckit-plan)
├── tasks.md          ← tareas atómicas con [P] para paralelas (generado por /speckit-tasks)
└── data-model.md     ← entidades específicas de esta feature (opcional)
```

## Notas

- Las specs son artefactos vivos. Si algo cambia durante la implementación, actualizar el spec.
- Si encontrás una contradicción entre el spec y un ADR, el ADR gana. Crear un nuevo ADR si el spec es correcto.
- Las features 004 y 007 tienen componentes front asociados en `sana-front/.specify/specs/`.
