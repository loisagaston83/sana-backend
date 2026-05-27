# ADR-0012: Spatie teams mode para roles multi-tenant

- **Estado:** Aceptada
- **Fecha:** 2026-05-27
- **Decisores:** Gaston (dev) + IA arquitecto (sesión 9)

## Contexto

NC-1 de la Phase 0 de SANA-1 (`/speckit-plan`). REGLA-016 y REGLA-020 exigen que los roles se
asignen **por par (usuario, operador)**: un mismo usuario puede ser Administrativo en el Operador A
y Recolector en el Operador B. REGLA-017 además exige recargar los permisos al cambiar de operador
activo.

`spatie/laravel-permission` por defecto asigna roles **globalmente** al usuario (`model_has_roles`
sin scope de tenant). Usar el comportamiento por defecto haría que un rol asignado en un operador
se aplique en todos los operadores del usuario, **violando el aislamiento multi-tenant** definido en
ADR-0003.

## Decisión

Activar el **modo teams de Spatie** con `team_id = operator_id`.

- Configurar `config('permission.teams') = true`.
- Publicar las migraciones de Spatie con la columna `team_id` en los pivots `model_has_roles` y
  `model_has_permissions`.
- El `team_id` se interpreta siempre como el `operator_id` del operador activo.

## Consecuencias

- Toda asignación de rol requiere setear `setPermissionsTeamId()` previamente. Esto lo hace el
  middleware `ResolveOperator` (ADR-0003) al resolver el operador activo desde el header
  `X-Operator-Id`, de modo que la asignación y la evaluación de roles operan sobre el operador
  correcto en cada request.
- Los pivots de Spatie llevan `team_id`; el global scope de `BelongsToOperator` **no** aplica a estos
  pivots porque Spatie maneja el filtrado por team internamente.
- Los permisos se siguen evaluando **por permiso** (`$user->can('x.y')`), sin cambios respecto de
  ADR-0002 y REGLA-019.
- Tests de aislamiento de roles **obligatorios**: un usuario con rol Admin en el Operador A no debe
  tener ese rol ni sus permisos en el Operador B.
- El cambio de operador activo (F5) recarga los permisos del nuevo par (usuario, operador) de forma
  natural, porque `setPermissionsTeamId()` cambia con el operador.

## Referencias

- ADR-0002 (Auth Sanctum + Spatie), ADR-0003 (multi-tenant por columna).
- REGLA-016, REGLA-020 (spec SANA-1).
- `research.md` sección G (resolución de NC-1) de `.specify/specs/001-auth-multi-tenant/`.
