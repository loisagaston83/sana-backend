# PR — SANA-3 Planificación de rutas

**Branch:** `feature/SANA-3-rutas-planificacion` → **base:** `develop`

**Título:**

```
feat(sana-3): planificación de rutas (SANA-3)
```

---

## Qué

Agrega el módulo de planificación de rutas del operador (dominio Logística): el
Administrativo define plantillas recurrentes y solicitudes bajo demanda, de las que
se generan rutas del día con paradas; les asigna chofer y vehículo y las publica.
Las rutas siguen una máquina de estados y se bloquean automáticamente 24h antes.

## Por qué

Es la feature SANA-3 (bloqueante de SANA-4/5/6/7). Habilita que el Recolector reciba
una ruta estable para ejecutar el retiro. Diseño en ADR-0023 (máquina de estados) y
ADR-0024 (lock window + materialización).

## Cómo

- 5 tablas nuevas (route_templates, route_template_stops, routes, route_stops,
  pickup_requests) con multi-tenant por operator_id (BelongsToOperator) y auditoría.
- Máquina de estados de Route: `status` no fillable, transiciones por métodos de
  dominio expuestas como endpoints de acción (publish/close). Guarda de publicación:
  paradas, asignación chofer/vehículo, CAA vigente (operador + generadores) y
  compatibilidad vehículo↔planta.
- Comandos idempotentes en el scheduler: `routes:materialize` (diario) y
  `routes:publish-due` (horario, lock window 24h).
- 14 permisos nuevos (route.*, route_template.*, pickup_request.*) asignados al
  Administrativo en RoleSeeder.
- Endpoints REST por bounded context (ver .specify/specs/003-rutas-planificacion/contracts/).

## Cómo probarlo

- `php artisan migrate && php artisan db:seed --class=PermissionSeeder && php artisan db:seed --class=RoleSeeder`
- `php artisan test` → 529 passed (44 de Logística).
- Flujo end-to-end en `.specify/specs/003-rutas-planificacion/quickstart.md`.
- Scheduler local: `php artisan schedule:work` (o invocar los comandos a mano).

## Riesgos

- Requiere correr el scheduler en producción (cron `schedule:run`) — infra nueva
  documentada en ADR-0024.
- Migración con 5 tablas nuevas: probada con migrate:fresh + tests en sqlite.
- Gap conocido (diferido): los "tipos de residuo esperados por parada" se derivan del
  generador/sucursal hasta que exista contracts (SANA-6) — a confirmar con Operativa.

## Checklist

- [x] Tests pasan localmente (529 passed, 0 failed).
- [x] Endpoints nuevos con test feature (incluye transiciones y guardas).
- [x] Decisiones técnicas nuevas con ADR (0023, 0024).
- [ ] `.env.example` — sin variables nuevas obligatorias (la cadencia del lock es por código; P23 diferida).
- [x] Migraciones probadas (RefreshDatabase en toda la suite).
- [x] Lint Pint limpio.

---

## Commits

```
5e98d9e feat(sana-3): plantillas, materialización, lock window y solicitudes (US2-US4)
0ed1701 feat(sana-3): crear y publicar rutas del día (US1)
7c17a17 feat(sana-3): esquema, modelos y permisos del módulo de rutas
86bebbd docs(sana-3): especificar el diseño de planificación de rutas
```

## Pasos para abrir el PR

Este repo no tiene `origin` configurado localmente. Una vez con la URL del remoto
Bitbucket:

```bash
git remote add origin git@bitbucket.org:<workspace>/sana-back.git
git push -u origin feature/SANA-3-rutas-planificacion
```

Luego crear el PR en Bitbucket con base `develop`, título y descripción de arriba.
