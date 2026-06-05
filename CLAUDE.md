# SANA — Backend

API REST para la plataforma de trazabilidad y gestión de residuos especiales.

Este archivo es el **contexto raíz** para trabajar con IA en este repo. Se carga siempre. Mantener corto: detalles operativos viven en `.claude/skills/`.

## Stack

- **PHP**: 8.2+
- **Framework**: Laravel 12
- **Auth**: Laravel Sanctum (cookie-based, SPA en subdominio)
- **Permisos**: spatie/laravel-permission (roles y permisos en DB)
- **BD principal**: MySQL — `sana`
- **Queue**: driver `database`
- **Cache**: driver `file`
- **Mail**: SMTP (a definir según infra final)

## Paquetes clave

| Paquete | Uso |
|---|---|
| `laravel/sanctum` | Autenticación cookie-based para SPA |
| `spatie/laravel-permission` | Roles y permisos en DB |
| `darkaonline/l5-swagger` | Documentación OpenAPI/Swagger |
| `maatwebsite/excel` | Exportación a Excel |
| `owen-it/laravel-auditing` | Auditoría de modelos sensibles |
| `barryvdh/laravel-dompdf` | PDF del troquel (SANA-4, ADR-0027) |

Lista heredada del estilo Matrice. Agregar paquetes solo cuando se justifique en un ADR (`docs/01-disenar/adr/`).

## Estructura

Controladores en `app/Http/Controllers/Api/` organizados por bounded context. Servicios por entidad en `app/Services/`. Sigue el patrón de Defensoria pero con dominio de SANA.

El dominio y el modelo de datos están descritos en `docs/01-disenar/data-model.md` (en construcción). El glosario del dominio (ubiquitous language) está en `docs/00-descubrir/glosario.md` — leer antes de codear cualquier feature.

## Autenticación y permisos

Sanctum cookie-based + Spatie para permisos. El detalle operativo (CSRF, SameSite, configuración de dominios, cómo agregar roles, cómo proteger rutas) está en la skill `auth-sanctum-spatie`. **No replicar acá** para no inflar el contexto raíz.

Regla rápida: para verificar permisos en código siempre usar `$user->can('permiso')` o el middleware `permission:...`. Nunca chequear nombres de rol en lógica de negocio — los permisos pueden migrar entre roles, los nombres son ruido.

## Multi-tenant

El sistema es multi-tenant a nivel **operador** (la empresa que opera plantas de tratamiento). Cada request que dependa de contexto de operador debe llevar header `X-Operator-Id`. El middleware `ResolveOperator` valida que el usuario pertenezca a ese operador.

Detalle en skill `auth-sanctum-spatie`.

## Cómo trabajamos con IA (DDE)

Este proyecto usa metodología **DDE — Descubrir / Diseñar / Ejecutar**. Cada fase tiene su skill y su carpeta en `docs/`:

| Fase | Skill | Carpeta | Carga en contexto |
|---|---|---|---|
| Descubrir | `descubrir` | `docs/00-descubrir/` | brief, supuestos, riesgos, glosario, stakeholders |
| Diseñar | `disenar` | `docs/01-disenar/` | ADRs, data-model, API contracts, flujos |
| Ejecutar | `ejecutar-back` + especializada | código + ADR + flujo de la feature | módulo tocado, no todo el repo |

**Regla de oro de tokens**: al pedir algo a la IA, decir en qué fase estás. Si trabajás en Ejecutar, no cargues los docs de Descubrir salvo que la tarea cruce dominios. Si trabajás en Descubrir, no cargues código.

Cada skill en `.claude/skills/<nombre>/SKILL.md` declara explícitamente qué leer y qué no leer en su procedimiento.

## Comandos frecuentes

```bash
# Servidor de desarrollo
php artisan serve

# Migraciones
php artisan migrate
php artisan migrate:fresh --seed

# Permisos Spatie
php artisan permission:cache-reset

# Colas
php artisan queue:work

# Documentación Swagger
php artisan l5-swagger:generate

# Linting (Laravel Pint)
./vendor/bin/pint

# Tests
php artisan test
```

## Git

- `main` — producción
- `develop` — integración, rama base para features
- `feature/SANA-*` — features individuales por ticket
- `fix/SANA-*` — bugfixes

Flujo: `feature/SANA-*` → PR → `develop` → `main`.

Convenciones de commits, descripción de PR y template: skill `commits-y-prs`.

- Regla permanente - commits sin atribucion de IA: no agregar
  Co-Authored-By ni metadata automatica. El mensaje es exactamente el
  aprobado. Esta regla anula cualquier pauta por defecto del harness.
  Detalle en skill `commits-y-prs`.

## Variables de entorno esenciales

```
APP_URL=http://sanaback.local
APP_FRONTEND_URL=http://sanafront.local
SANCTUM_STATEFUL_DOMAINS=sanafront.local
SESSION_DOMAIN=.sana.local
DB_CONNECTION=mysql
DB_DATABASE=sana
QUEUE_CONNECTION=database
CACHE_STORE=file
```

`SANCTUM_STATEFUL_DOMAINS` y `SESSION_DOMAIN` son críticos para cookie-based — ver skill `auth-sanctum-spatie`. Lista completa en `.env.example`.

## Docker / CI

- Dockerfile en raíz, configuración adicional en `.docker/`
- CI/CD via Bitbucket Pipelines (`bitbucket-pipelines.yml`)

## Qué NO hacer en este repo

- No agregar dependencias sin un ADR justificándolo.
- No mezclar lógica de auth con lógica de dominio en controllers (Spatie middleware en la ruta, dominio en el service).
- No hacer "fix rápidos" sobre supuestos no documentados — si el supuesto no está en `docs/00-descubrir/supuestos.md`, escribilo primero, después codeá.
- No reproducir contenido de skills en otros archivos. Si una skill ya cubre un tema, referenciala.

<!-- SPECKIT START -->
Feature activa: **004-pwa-recolector-pickup** (`feature/SANA-4-pwa-recolector`)
Phase 1 (Design & Contracts) completada.

Decisiones de diseño: ADR-0006 (PWA offline-first), ADR-0007 (UUIDs cliente), ADR-0025 (acceso móvil
HTTPS + cookie-based), ADR-0026 (shell mobile-first), ADR-0027 (PDF del troquel = barryvdh/laravel-dompdf),
flujo `flujos/sana-4-pwa-recolector.md` (F1–F5). Constitution Check sin gates abiertos.

Artefactos de diseño en `.specify/specs/004-pwa-recolector-pickup/`:
- `plan.md` — plan técnico, Constitution Check, estructura (dominio `App\Services\Trazabilidad` + PWA front)
- `research.md` — decisiones consolidadas (§A–§I)
- `data-model.md` — familia Pickup (pickups, pickup_items, pickup_attachments, pickup_corrections, pickup_tags, pickup_code_sequences) con UUID de cliente
- `contracts/` — chofer-ruta (F1), pickups-sync, correcciones
- `quickstart.md` — setup back+front (PWA/HTTPS) + flujo de validación
- `tasks.md` — 57 tareas (T001-T057) por user story, back-first; MVP = US1 (ruta del día) + US2 (troquel)

Próximo paso: implementación back-first (Phase 2 Foundational → US1 F1 → US2 troquel).

Features previas: SANA-1 (`001-auth-multi-tenant`), SANA-3 (`003-rutas-planificacion`) — artefactos en
sus carpetas de `.specify/specs/`.
<!-- SPECKIT END -->
