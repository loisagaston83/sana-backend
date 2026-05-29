# ADR-0015: Adopción de owen-it/laravel-auditing para auditoría de entidades de dominio

- **Estado:** Aceptada
- **Fecha:** 2026-05-28
- **Decisores:** Gastón (dev senior) + IA arquitecto (sesión V16 / T01-N)

## Contexto

REGLA-029 y la doc de SANA-1 (data-model, tasks T03-G/H/K) establecen que 8 entidades de dominio deben auditarse: Operator, User, Generator, GeneratorSucursal, GeneratorResponsible, Vehicle, Driver, Plant. El CLAUDE.md ya lista `owen-it/laravel-auditing` como dependencia clave, pero el paquete no está en `composer.json` y la tabla `audits` no existe (verificado en inventario read-only de V16). La regla "no agregar dependencias sin ADR" exige este artefacto antes del `composer require`.

tasks.md T01-N ("Infra jobs / verificar skeleton") instruye publicar la migración de `audits`, verificar el campo `tags` y agregar un índice sobre `tags` si falta.

Se descartó `spatie/laravel-activitylog`: la doc del proyecto (REGLA-029, data-model) ya está escrita contra el modelo de owen-it (`auditable_*`, `old_values`/`new_values`, `tags`); cambiar implicaría reescribir spec sin beneficio que lo justifique.

Separación de responsabilidades (corrige una nota de contexto que se propagó sola desde V13 fusionando ambas como "diferido", sin haber sido nunca una decisión):

1. La **tabla** `audits` (schema/infra) corresponde a **T01-N** — infra framework-adjacent, igual que jobs/failed_jobs/personal_access_tokens; no es entidad de dominio y no requiere modelos.
2. El **trait** `Auditable` sobre las 8 entidades (comportamiento Eloquent) corresponde a **T03** — no existe hasta que existen los modelos.

## Decisión

**Adoptar `owen-it/laravel-auditing` en su línea 14.x (`^14.0`), compatible con Laravel 12.60.2 + PHP 8.2.18 (soporte activo, requiere PHP >= 8.2).**

Implementación en T01-N:
- `composer require owen-it/laravel-auditing:^14.0`.
- Publicar la migración de `audits` (tag `migrations`).
- La columna `tags` ya viene en el schema default → no se agrega.
- Agregar índice `idx_audits_tags` sobre `tags` (no viene por default), para habilitar el filtrado del audit trail por operador.
- `auditable_id` queda como `unsignedBigInteger` (morphs estándar), que matchea con la PK `id` bigint de las entidades de dominio. No se usa uuid.
- La tabla `audits` NO lleva `operator_id`: es infra transversal, no entidad de dominio.

Diferido a T03 (referenciado, fuera de alcance de este ADR):
- Aplicar el trait `Auditable` a las 8 entidades.
- Poblar `tags` con `operator_id` (vía `getAuditTags`/`transformAudit`) para el scope multi-tenant del audit trail.

## Consecuencias

- **Dependencia:** nueva dependencia de producción (mantenimiento, upgrades). Resuelve la deuda #1 arrastrada desde V13/V14/V15 (owen-it listado pero ausente).
- **Schema:** `audits` se crea con el schema default de owen-it 14.x + `idx_audits_tags`. `tags` ya presente; sin `operator_id`.
- **Multi-tenant:** el aislamiento del audit trail por operador depende de que T03 popule `tags` con `operator_id`. Si T03 no lo hace, la auditoría queda global. Riesgo a cerrar en T03.
- **auditable_id:** elegido bigint (`id`). Si en T03 surgiera un requisito de auditar por uuid, habría que alterar la tabla. Se eligió bigint por matchear las PK y ser la opción de menor retrabajo.
- **Tests:** se agrega `AuditsSchemaTest` (schema de `audits` + `idx_audits_tags`), driver SQLite in-memory. Desbloquea T03.
- **Desbloqueo:** T03 puede aplicar el trait una vez instalado el paquete y creada la tabla.

## Referencias

- ADR-0012 — Spatie teams (multi-rol/multi-operador).
- REGLA-029 — auditoría de entidades de dominio.
- tasks.md T01-N (tabla `audits`) / T03-G, T03-H, T03-K (trait Auditable).
- owen-it/laravel-auditing 14.x — compat Laravel 11–13 / PHP >= 8.2 (soporte activo).
- Commit de implementación: (completar tras FASE 2 — `feat(database): add audits table…`).
