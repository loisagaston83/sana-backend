# SANA Backend — Constitution

Principios y restricciones que gobiernan **todo** el desarrollo del backend de SANA. Claude Code lee este archivo al inicio de cada sesión. Si una decisión de implementación contradice algo de acá, frena y consulta antes de proceder.

Para entender el dominio completo, leer en orden:
1. `docs/00-descubrir/brief.md` — qué resuelve SANA y para quién.
2. `docs/00-descubrir/glosario.md` — vocabulario del dominio (Pickup, Troquel, Operador, etc.).
3. `docs/01-disenar/data-model.md` — entidades, atributos, relaciones.
4. `docs/01-disenar/moscow.md` — qué entra al MVP y qué no.
5. `docs/01-disenar/adr/` — decisiones técnicas ya tomadas (no reabrir sin un ADR nuevo).

---

## I. Stack y plataforma (no negociable)

- **Backend:** PHP 8.2+ con Laravel 12.
- **Base de datos:** MySQL. Sin PostgreSQL, sin SQLite en producción.
- **Auth:** Sanctum cookie-based + Spatie `laravel-permission`. Sin Keycloak, sin JWT externo.
- **Roles:** Generador, Recolector, Operador, Administrativo, Gerencia. Definidos en `PermissionSeeder`.
- **Multi-tenant:** a nivel `Operator`. Todo modelo de dominio tiene `operator_id` + trait `BelongsToOperator` con global scope. Ver ADR-0003.
- **Queue:** driver `database`. Sin Redis en MVP.
- **Cache:** driver `file`. Sin Redis en MVP.
- **Storage:** S3 o compatible para PDFs, fotos de Pickups, troqueles.

Si algo no está en esta lista, crear un ADR antes de implementarlo.

## II. Arquitectura interna (patrón Matrice)

```
Request → FormRequest (validación) → Controller (skinny)
       → Service (lógica de negocio, transacciones)
       → Model (Eloquent, relaciones, scopes)
       → Resource (forma de salida JSON)
       → Response
```

- Controllers en `app/Http/Controllers/Api/<BoundedContext>/`. Delegan al service.
- Services en `app/Services/<BoundedContext>/`. Toda la lógica de negocio vive acá.
- Auth en la ruta, no en el service. Middleware `auth:sanctum` + `permission:...` + `operator`.
- Transacciones en `DB::transaction()` en todo lo que toca más de una tabla.
- Jobs en queue para operaciones diferibles (emails, PDFs, exports).

## III. Entidades offline — UUIDs en cliente (no negociable)

Las entidades capturables offline tienen dos IDs:
- `id bigint auto_increment` — uso interno (JOINs, índices). No se expone en API.
- `uuid char(36) unique` — generado en cliente (PWA). Es el ID que viaja por la API.

Entidades offline en MVP: `Pickup`, `PickupItem`, `PickupAttachment`, `PickupCorrection`.

El servidor acepta el UUID del cliente y no genera uno nuevo. Si llega el mismo UUID dos veces, devuelve 200 con el registro existente (idempotencia). Ver ADR-0007.

## IV. Tests (NON-NEGOTIABLE)

No hay QA externo. Los tests son la única red de seguridad.

Obligatorio en cada feature:
- Test feature para todo endpoint que cambia estado del sistema (POST, PATCH, DELETE).
- Test unitario para lógica de negocio en services.
- Tests de aislamiento multi-tenant: usuario de Operador X no puede ver/modificar datos del Operador Y.
- Tests de permisos: usuario sin permiso recibe 403, no autenticado recibe 401.

Sin test la tarea no está terminada. Ver skill `testing-laravel` para patrones.

## V. Reglas de negocio críticas del dominio

Estas reglas nunca se violan:

- Pickup completado es inmutable. Correcciones via PickupCorrection con aprobación del Admin.
- CAA vencido bloquea la asignación de Route y la creación de Pickup.
- Discrepancia de peso en Reception: 0-5% silencioso, 5-15% flag, >15% confirmación operario.
- Regla de 24h: alerta cuando quedan menos de 4h desde primer Pickup sin Reception activa.
- Troquel PDF es inmutable una vez generado. PickupCorrection genera PDF hijo encadenado.
- Invoice siempre en estado draft hasta aprobación explícita del Admin.
- SANA no integra SIMEL ni AFIP en el MVP.

## VI. Convenciones de código

- Nombres en inglés en código. Mensajes user-facing en español rioplatense.
- Comentarios solo para el por qué, nunca el qué.
- Códigos de error: `{ code: "pickup.invalid_state", message: "..." }`.
- Verificar permisos siempre por permiso: `$user->can('pickup.create')`, nunca por nombre de rol.
- Linting: Laravel Pint antes de cada commit.
- Timestamps: UTC en DB, renderizados en `operator.default_timezone`.
- Coordenadas: `DECIMAL(10,7)` WGS84.

## VII. Git y PRs

- Branches: `feature/SANA-N-descripcion-corta`.
- Commits: `feat(scope): descripción imperativa`. Ver skill `commits-y-prs`.
- PRs a `develop`, nunca a `main` directamente.

## VIII. Won't Have en MVP

Si aparece una tarea relacionada con esto, rechazarla y referir a `docs/01-disenar/moscow.md`:

- Integración con SIMEL o AFIP.
- RAG sobre normativa, computer vision, VRP/OR-Tools.
- App nativa, firma digital AFIP/blockchain.
- Tracking GPS continuo.
- Etapa 4 (Tratamiento) y Etapa 5 (Adoquines) en detalle.

## IX. Diseño anticipado de agentes IA (V2)

La arquitectura de agentes IA para V2 está documentada en `docs/01-disenar/agentes/`.
Esta documentación es referencia de diseño, no alcance del MVP.

Reglas para el MVP derivadas del diseño de agentes:
- Los Services de Laravel deben organizarse en namespaces que correspondan a los futuros agentes: `App\Services\Trazabilidad`, `App\Services\Logistica`, `App\Services\Reportes`
- Los Services no deben depender directamente unos de otros; si necesitan datos de otro dominio, los obtienen vía interfaz pública (método del Service, no query directa a la tabla del otro dominio)
- Esta organización facilita la extracción de agentes en V2 sin reescritura

Referencia: ADR-0009.

## X. Flujo SDD con spec-kit

Para cada feature del MoSCoW:

```
/speckit-specify  → describe la feature (basarse en moscow.md y docs/01-disenar/flujos/)
/speckit-clarify  → si hay ambigüedad antes de planificar
/speckit-plan     → plan técnico con Laravel 12 + este stack
/speckit-tasks    → breakdown con [P] para tareas paralelas
/speckit-implement → ejecutar
```

Specs en `.specify/specs/<NNN>-<feature>/`. Nombre del directorio = ticket Jira (SANA-N).

Antes de /speckit-implement verificar:
- ADRs relevantes leídos.
- Flujo de la feature en `docs/01-disenar/flujos/`.
- Entidades en `docs/01-disenar/data-model.md`.
