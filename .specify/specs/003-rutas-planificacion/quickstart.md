# Quickstart — SANA-3 Planificación de rutas

Setup local y flujo de validación end-to-end. Asume SANA-1/SANA-2 ya seedeados (operadores, plantas,
choferes, vehículos, generadores con sucursales, tipos de residuo y sus pivotes de compatibilidad).

## Setup

```bash
# Migraciones nuevas de SANA-3 (route_templates, _stops, routes, route_stops, pickup_requests)
php artisan migrate

# Permisos: el PermissionSeeder levanta el catálogo (incluye route.*/route_template.*/pickup_request.*)
# y RoleSeeder los asigna al rol Administrativo
php artisan db:seed --class=PermissionSeeder
php artisan db:seed --class=RoleSeeder
php artisan permission:cache-reset

# Scheduler (local): corre los comandos programados de materialización y bloqueo
php artisan schedule:work    # en prod: cron * * * * * php artisan schedule:run
```

Comandos disponibles (también invocables a mano para validar):

```bash
php artisan routes:materialize    # genera Routes draft desde templates activas (idempotente)
php artisan routes:publish-due    # publica las Routes draft dentro de la ventana de 24h (idempotente)
```

Todos los requests al API requieren header `X-Operator-Id: <uuid del operador>` + sesión Sanctum.

## Flujo de validación (happy path)

Actor: usuario con rol **Administrativo** del operador.

1. **Crear plantilla recurrente** (US2)
   `POST /route-templates` con `plant_uuid`, `recurrence {freq:"weekly", days_of_week:[1,3,5]}` y la
   lista de paradas (sucursales + orden). → 201, plantilla `active`.

2. **Materializar** (US2)
   `php artisan routes:materialize`. → existe una Route en `draft` por cada fecha prevista dentro del
   horizonte, con sus `route_stops` copiados.
   Correr el comando otra vez → **no** se crean duplicados (FR-013).

3. **Asignar y publicar** (US1)
   `PATCH /routes/{uuid}` asignando `driver_uuid` y `vehicle_uuid` (ambos del operador).
   `POST /routes/{uuid}/publish`. → 200, `status: published`, `published_at` seteado. La ruta queda
   visible para el chofer asignado (`route.view_own`, consumo en SANA-4).

4. **Bloqueo automático** (US3)
   Alternativa a publicar a mano: con una Route `draft` apta cuya `scheduled_at` cae dentro de 24h,
   correr `php artisan routes:publish-due`. → pasa a `published`. Las de fecha > 24h siguen en `draft`.

5. **Solicitud bajo demanda** (US4)
   `POST /pickup-requests` (sucursal, urgencia). → `pending`.
   `POST /pickup-requests/{uuid}/assign` con `route_uuid`. → `assigned`, vinculada a la Route.

## Casos de error a validar (tests obligatorios — Constitución Art. IV)

| Escenario | Esperado |
|---|---|
| Publicar ruta sin chofer/vehículo | 422 `route.missing_assignment` |
| Publicar con CAA del operador o de un generador vencido | 422 `route.caa_expired` |
| Publicar con vehículo/planta incompatibles con un tipo de residuo | 422 `route.incompatible_residue` |
| Editar paradas/chofer/vehículo de una ruta ya publicada | 422 `route.locked` |
| Publicar ruta sin paradas | 422 `route.no_stops` |
| Asignar chofer/vehículo/sucursal de **otro** operador | 422 (cross-tenant) |
| Usuario sin permiso `route.publish` | 403 |
| Sin autenticar | 401 |
| Aislamiento multi-tenant: operador X no ve rutas de operador Y | 404 / lista vacía |
| `routes:materialize` y `routes:publish-due` corridos N veces | 0 duplicados, 0 doble-publicación |

## Definición de hecho (DoD)

- Migraciones + modelos + services + controllers + requests + resources + rutas con `can:`.
- Permisos en `Permissions.php` + asignación en `RoleSeeder`.
- Dos comandos artisan + entradas en el scheduler.
- Tests: transiciones de estado, guardas de publicación, idempotencia de comandos, aislamiento
  multi-tenant, permisos (401/403). `./vendor/bin/pint` limpio.
