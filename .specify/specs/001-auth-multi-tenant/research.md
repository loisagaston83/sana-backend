# Phase 0 — Research: SANA-1 (Auth + multi-tenant + CRUDs base)

> **Estado del documento:** borrador alineado con spec borrador (`spec.md` pendiente de
> aprobación de Pablo). Sujeto a ajuste post-aprobación del sponsor y tras confirmar las
> decisiones provisionales de Auth. Generado por `/speckit-plan` (Phase 0), research **inline**.
>
> **Fuentes consultadas:** `spec.md`, `.specify/memory/constitution.md`, ADR-0001/0002/0003/0004/0008,
> `docs/01-disenar/flujos/sana-1-auth.md`, `docs/01-disenar/data-model.md`.
>
> **Regla de interpretación aplicada (instrucción de sesión):** las decisiones provisionales y las
> cerradas se toman como **dadas**, NO como NEEDS CLARIFICATION. Solo se marca NEEDS CLARIFICATION
> lo que NO está cubierto por spec, constitución ni ADRs. Las NEEDS CLARIFICATION no se resuelven
> inventando.

---

## A. Contexto técnico — resuelto por constitución y ADRs

No genera NEEDS CLARIFICATION: todo el Technical Context del plan está fijado por fuentes vigentes.

- **Decision:** PHP 8.2+ / Laravel 12. **Source:** Constitución Art. I + ADR-0001. **Rationale:** stack no negociable Matrice.
- **Decision:** MySQL como BD principal (`sana`). **Source:** Constitución Art. I + ADR-0001. **Rationale:** sin PostgreSQL/SQLite en prod.
- **Decision:** Auth Sanctum cookie-based (cookie HttpOnly, `GET /sanctum/csrf-cookie` antes de `POST /login`, `SESSION_DOMAIN`/`SANCTUM_STATEFUL_DOMAINS`). **Source:** ADR-0002 + Constitución Art. I. **Rationale:** SPA en subdominio, sin tokens en JS.
- **Decision:** Permisos vía `spatie/laravel-permission`, evaluados por permiso (`$user->can('x.y')`), nunca por rol. **Source:** ADR-0002 + Constitución Art. VI + REGLA-019/020.
- **Decision:** Multi-tenant por columna `operator_id` + trait `BelongsToOperator` (global scope + auto-set en `creating`) + middleware `ResolveOperator` (header `X-Operator-Id`). **Source:** ADR-0003 + Constitución Art. I.
- **Decision:** Arquitectura FormRequest → Controller (skinny) → Service → Model → Resource; auth en la ruta (`auth:sanctum` + `permission:...` + `operator`). **Source:** Constitución Art. II.
- **Decision:** Queue driver `database`, cache driver `file`, sin Redis en MVP. **Source:** Constitución Art. I + ADR-0011.
- **Decision:** Bajas lógicas (`deleted_at`) en entidades de dominio; auditoría con `owen-it/laravel-auditing`; timestamps UTC; coordenadas `DECIMAL(10,7)` WGS84. **Source:** Constitución Art. VI + flujo §8 + data-model convenciones.
- **Decision:** Entidades de SANA-1 son online-only (UUID generado en server vía `HasUuids`). Los UUID de cliente (ADR-0007 / Art. III) aplican solo a entidades offline (Pickup y derivados), que NO son de SANA-1. **Source:** flujo §8 + Constitución Art. III.
- **Decision:** Testing con PHPUnit (`php artisan test`); obligatorios tests de aislamiento multi-tenant y de permisos (403 sin permiso, 401 sin auth). **Source:** Constitución Art. IV.
- **Decision:** Project Type = web service (backend API). Este repo es backend; el frontend Vue 3 es repo separado (sana-front). **Source:** ADR-0001 + CLAUDE.md.
- **Performance/Scale:** sin objetivos de req/s definidos; SLA 95% uptime mensual. **Source:** ADR-0008. **Nota:** N/A para el diseño de SANA-1.

---

## B. Decisiones provisionales (input EXPLÍCITO del equipo — no resueltas por research)

Tomadas como dadas. Requieren confirmación del equipo/Pablo antes de implementar. Si cambian,
ajustar H-RECOL-01, H-ADMIN-02, H-USER-01/02 y flujos F1/F2/F5.

1. **Decision:** Login del Recolector = login único con redirección por rol (no login separado).
   **Source:** spec §9 (provisionales, fila 1) + flujo §1/§9. **Status:** pendiente confirmación del equipo (no resuelto por research).
2. **Decision:** Solo el Admin crea usuarios; sin self-registration.
   **Source:** spec §9 (provisionales, fila 2) + flujo §9 + REGLA-023. **Status:** pendiente confirmación del equipo (no resuelto por research).
3. **Decision:** Un usuario puede pertenecer a N operadores (multi-operador habilitado; pivot `operator_user`).
   **Source:** spec §9 (provisionales, fila 3) + flujo §9 + REGLA-016. **Status:** pendiente confirmación del equipo (no resuelto por research).

---

## C. Decisiones cerradas con criterio conservador MVP (tomadas en sesión previa)

Tomadas como dadas. No requieren confirmación adicional para arrancar (salvo la nota regulatoria de password).

1. **Decision:** Política de password = mínimo 8 caracteres, sin complejidad/expiración/historial.
   **Source:** spec §9 (cerradas, 1) + REGLA-003 + flujo §9.1. **Rationale:** criterio conservador MVP.
   **Nota de dependencia externa (no bloqueante para data-model/contracts):** revisar con especialista regulatorio (OPDS, Ley 24.051) antes de implementar; podría forzar ajuste de política.
2. **Decision:** Bloqueo por intentos = 5 intentos fallidos consecutivos → bloqueo 15 min.
   **Source:** spec §9 (cerradas, 2) + REGLA-004 + flujo §9.2. **Rationale:** criterio conservador MVP. (Mecanismo de persistencia: ver NC-4.)
3. **Decision:** Rate limit de recuperación = 3 solicitudes/hora por email, silencioso.
   **Source:** spec §9 (cerradas, 3) + REGLA-011 + flujo §9.3. **Rationale:** criterio conservador MVP.
4. **Decision:** Permisos = solo roles preestablecidos, sin UI de permisos granulares; permisos por rol en seed.
   **Source:** spec §9 (cerradas, 4) + REGLA-022 + flujo §9.4. **Rationale:** criterio conservador MVP.
5. **Decision:** Roles = 5 fijos (Generador, Recolector, Operador, Administrativo, Gerencia), sin custom; poblados por seed.
   **Source:** spec §9 (cerradas, 5) + REGLA-021 + flujo §9.5. **Rationale:** criterio conservador MVP.
6. **Decision:** Sin self-service de perfil; el usuario autenticado solo cambia su propia contraseña.
   **Source:** spec §9 (cerradas, 6) + REGLA-024 + flujo §9.6. **Rationale:** criterio conservador MVP.

---

## D. NEEDS CLARIFICATION (gaps/conflictos reales, NO cubiertos por spec/constitución/ADRs)

Surgen del cruce entre `spec.md`, `flujo sana-1-auth.md` y `data-model.md`. No se resuelven acá.

### NC-1 — Scoping de roles Spatie por operador (HIGH)
**NEEDS CLARIFICATION:** REGLA-016/020 y flujo §2 exigen roles asignados **por par (usuario, operador)**, y REGLA-017 recarga permisos al cambiar de operador. Pero Spatie `laravel-permission` por defecto asigna roles **globalmente** al usuario (`model_has_roles` sin scope de tenant). Lograr roles por operador requiere el modo **teams** de Spatie (columna `team_foreign_key`/`team_id` en los pivots) o un mecanismo custom. Ni spec, ni ADR-0002, ni data-model.md lo definen (data-model solo dice "vía Spatie model_has_roles + model_has_permissions").
**Status:** bloqueante para Phase 1 — afecta data-model (migraciones de pivots Spatie) y contracts (recarga de permisos en cambio de operador). NO inventar.

### NC-2 — CAA: ¿a nivel Operator, Generator o ambos? (HIGH — conflicto entre fuentes)
**NEEDS CLARIFICATION:** `data-model.md` pone CAA en `operators` (`caa_number`, `caa_expires_at`) y **NO** en `generators`. Pero flujo §6 (tabla Generador), spec H-ADMIN-05/06 y REGLA-035 dicen que el **Generador** tiene CAA y necesita "CAA vigente" para pasar a `active`. Y REGLA-042 habla de "CAA vencido **del operador**" como bloqueante de operaciones. Conflicto directo: ¿el CAA es del operador, del generador, o ambos a distinto propósito?
**Status:** bloqueante para Phase 1 — afecta migración de `generators` (¿agregar `caa_number`/`caa_expires_at`?) y la validación prospect→active (REGLA-035). NO inventar.

### NC-3 — Estado "cuenta no activada" no modelado (HIGH)
**NEEDS CLARIFICATION:** `data-model.md` define `users.status enum: active, suspended` (2 valores). Pero spec (edge cases §6 "cuenta no activada", H-ADMIN-03 filtro por "no activado") y flujo F2 (usuario creado con password temporal, pendiente de activar vía link) requieren representar un estado "no activada / pendiente". No está definido cómo: ¿tercer valor de enum (`pending`/`invited`)?, ¿`activated_at` nullable?, ¿`password` null?
**Status:** bloqueante para Phase 1 — afecta migración `users` y la lógica de login (mensajes y transiciones). NO inventar.

### NC-4 — Persistencia del bloqueo por intentos fallidos (MEDIUM)
**NEEDS CLARIFICATION:** La política (5/15min, REGLA-004) está cerrada, pero el **mecanismo de persistencia** no: `users` no tiene `failed_login_attempts` ni `locked_until`. ¿Columnas en `users`, cache (`file`), o tabla aparte? Además, el flujo F1 exige **notificar por email** al usuario cuando se bloquea, lo que sugiere algo más que el RateLimiter cache-based estándar de Laravel.
**Status:** bloqueante para Phase 1 si la solución es DB-backed (afecta migración `users`). NO inventar.

### NC-5 — GeneratorResponsible: ¿colgado de Generador o de Sucursal? (MEDIUM)
**NEEDS CLARIFICATION:** `data-model.md` define `generator_responsibles.sucursal_id` (cuelga de **sucursal**). Pero spec H-ADMIN-07 y REGLA-035 hablan de Responsibles "por cada **Generador**" y de "al menos un GeneratorResponsible" para activar el Generador. Ambigüedad: ¿la regla de activación cuenta responsibles a nivel Generador (cualquier sucursal) o por sucursal?
**Status:** bloqueante para Phase 1 — afecta la relación en data-model y la validación prospect→active + endpoints de Responsibles. NO inventar.

### NC-6 — ¿El CRUD de `generator_sucursales` entra en SANA-1? (MEDIUM — scope)
**NEEDS CLARIFICATION:** Ninguna historia describe crear/editar Sucursales, pero: (a) los Responsibles cuelgan de Sucursal (NC-5), (b) el GPS del Generador vive en Sucursal (REGLA-040 / data-model), (c) las route stops referencian `sucursal_id`. Sin Sucursal, un Generador no tiene dónde colgar Responsibles ni coordenadas. H-ADMIN-05 (crear Generador) solo pide CUIT/razón social/categoría/CAA, sin sucursal.
**Status:** bloqueante para Phase 1 — afecta scope de endpoints (contracts) y el flujo de alta de Generador. NO inventar (definir si entra o se difiere).

### NC-7 — Almacenamiento de tokens de activación (MEDIUM)
**NEEDS CLARIFICATION:** Recuperación de password (F3a, 60min, single-use) puede usar el `password_reset_tokens` estándar de Laravel (convención, no invención). Pero el **token de activación de cuenta** (F2, 48h, single-use, renovable) es un flujo distinto sin tabla modelada en data-model.md.
**Status:** bloqueante para Phase 1 — afecta data-model (¿tabla `invitations`/`activation_tokens`?). Recovery: cubierto por convención Laravel; activación: gap real. NO inventar.

### NC-8 — Provisión de Operators (tenants) y ausencia de super-admin (LOW-MEDIUM)
**NEEDS CLARIFICATION:** Los 5 roles no incluyen un super-admin de plataforma, y REGLA-025 limita al Admin a crear usuarios solo en operadores a los que él pertenece. No hay historia ni endpoint para **dar de alta un Operator**. ¿Los operadores se crean por seed/manual o existe un actor no modelado?
**Status:** no bloqueante para data-model core, pero sí para el **plan de seed** y para definir cómo existen los operadores en la demo. NO inventar.

---

## E. Notas de reconciliación (no son NEEDS CLARIFICATION — resueltas por una fuente)

- **`users.last_login_at`:** el flujo F1 lo nombra explícitamente ("se persiste en `users.last_login_at`") pero `data-model.md` no lista la columna. Resuelto por el flujo → agregar la columna en la migración `users`. Reconciliar data-model.
- **`vehicles.allowed_states` + pivot `vehicle_residue_type`:** data-model define ambos; la spec/flujo solo mencionan `tipos_residuo_permitidos`. El pivot cubre el requisito; `allowed_states` (estado físico) es campo extra, no conflicto.
- **Naming inglés:** data-model usa nombres en inglés (`business_name`, `license_expires_at`), el flujo usa español (`razon_social`, `vencimiento_licencia`). Constitución Art. VI manda código en inglés → prevalece data-model. Reconciliación de naming, no ambigüedad.

---

## F. Resumen de bloqueantes para Phase 1

| ID | Tema | Severity | ¿Afecta data-model? | ¿Afecta contracts? |
|---|---|---|---|---|
| NC-1 | Roles Spatie por operador (teams vs custom) | HIGH | Sí (pivots Spatie) | Sí (recarga permisos) |
| NC-2 | CAA Operator vs Generator (conflicto) | HIGH | Sí (`generators`) | Indirecto (validación) |
| NC-3 | Estado "cuenta no activada" | HIGH | Sí (`users`) | Sí (login) |
| NC-4 | Persistencia bloqueo por intentos | MEDIUM | Sí si DB-backed (`users`) | No |
| NC-5 | Responsible por Generador vs Sucursal | MEDIUM | Sí (relación) | Sí (endpoints) |
| NC-6 | ¿Sucursal CRUD en SANA-1? (scope) | MEDIUM | No (ya existe) | Sí (endpoints) |
| NC-7 | Tokens de activación | MEDIUM | Sí (tabla nueva) | Sí (activación) |
| NC-8 | Provisión de Operators / super-admin | LOW-MEDIUM | No | Plan de seed |

**Phase 1 NO debe arrancar sin decisión sobre NC-1, NC-2 y NC-3 como mínimo** — son los que tocan
el corazón de data-model (`users`, `generators`, pivots Spatie) y bloquean tanto migraciones como
contratos. NC-4..NC-8 pueden necesitar decisión según cómo se resuelvan los anteriores.

---

## G. Resolución de NEEDS CLARIFICATION

Resueltas por decisión de Gaston (dev senior) + IA arquitecto en sesión 9, sobre el research de
Phase 0. Las HIGH quedan formalizadas como ADRs nuevos; las MEDIUM/LOW como notas en esta sección.

### Resoluciones

- **NC-1 (HIGH)** → **ADR-0012**: Spatie teams mode con `team_id = operator_id`.
- **NC-2 (HIGH)** → **ADR-0013**: Doble régimen CAA (Operator + Generator).
- **NC-3 (HIGH)**: Extender `users.status` enum agregando `pending_activation`. Columna
  `activated_at TIMESTAMP NULL` en `users`.
- **NC-4 (MEDIUM)**: DB-backed. Columnas en `users`: `failed_login_attempts INT DEFAULT 0`,
  `locked_until TIMESTAMP NULL`. Sin tabla aparte, sin cache (alineado con stack sin Redis).
- **NC-5 (MEDIUM)**: Responsibles por Sucursal (matchea el data-model heredado). REGLA-035 se
  reformula a nivel Sucursal en lugar de Generador.
- **NC-6 (MEDIUM)**: Sucursal CRUD entra en scope de SANA-1. Sin Sucursal no se puede dar de alta un
  Generator funcional (Responsibles cuelgan de Sucursales).
- **NC-7 (MEDIUM)**: Tabla nueva `user_activation_tokens` (`user_id`, `token UNIQUE`, `expires_at`,
  `used_at NULL`). Recovery usa `password_reset_tokens` estándar de Laravel.
- **NC-8 (LOW-MED)**: Provisión de Operators y primer super-admin vía seeder de Laravel. Documentar
  en runbook al cierre de SANA-1.

### Reformulaciones de reglas derivadas

- **REGLA-035 antes:** "Solo GeneratorResponsibles designados pueden firmar troqueles".
- **REGLA-035 reformulada:** "Solo GeneratorResponsibles designados a la Sucursal del Pickup pueden
  firmar troqueles. Adicionalmente, el Generator debe estar activo y con CAA vigente".

---

*Phase 0 completa y NEEDS CLARIFICATION resueltas (ver sección G). Lista para avanzar a Phase 1
(Design & Contracts) con las decisiones de la sección G como input — pendiente confirmación del dev.*
