---
name: auth-sanctum-spatie
description: Activar cuando la tarea toca autenticación, autorización, sesiones, login, logout, CSRF, cookies, roles, permisos, multi-tenant, o el operador activo. También cuando el usuario menciona Sanctum, Spatie, "permisos en la ruta", "este usuario no puede", "el guard no funciona", "qué rol tiene que tener". Cubre la implementación de auth cookie-based de Sanctum + Spatie laravel-permission + el contexto de operador activo en SANA.
---

# Skill: Autenticación y Permisos (Sanctum + Spatie)

Implementación de auth y permisos para SANA backend. Esta skill encapsula reglas operativas que evitan errores frecuentes; si modificás algo de esta área, leela completa.

## Decisión de fondo

Sanctum **cookie-based**, no token. El frontend SPA corre en un subdominio del mismo dominio raíz que el backend. La sesión vive en una cookie `HttpOnly` que el navegador maneja.

Roles y permisos en DB via `spatie/laravel-permission`. Los **permisos** son la fuente de verdad en lógica; los **roles** son colecciones de permisos para conveniencia operativa.

ADR de referencia: `docs/01-disenar/adr/0002-auth-sanctum-spatie.md`.

## Configuración mínima

### `.env`

```
SESSION_DRIVER=database
SESSION_DOMAIN=.sana.local
SESSION_SECURE_COOKIE=true   # en producción
SANCTUM_STATEFUL_DOMAINS=sanafront.local,sana.local
SANCTUM_GUARD=web
```

- `SESSION_DOMAIN` empieza con punto: la cookie aplica al dominio raíz y todos sus subdominios.
- `SANCTUM_STATEFUL_DOMAINS` debe incluir el dominio del SPA. En desarrollo agregar `localhost:5173` si aplica.

### `config/cors.php`

```php
'paths' => ['api/*', 'sanctum/csrf-cookie', 'login', 'logout'],
'allowed_origins' => [env('APP_FRONTEND_URL')],
'supports_credentials' => true,   // crítico
```

### `bootstrap/app.php`

```php
->withMiddleware(function (Middleware $middleware) {
    $middleware->statefulApi();   // habilita cookie auth en api routes
    $middleware->alias([
        'permission' => \Spatie\Permission\Middleware\PermissionMiddleware::class,
        'role'       => \Spatie\Permission\Middleware\RoleMiddleware::class,
        'operator'   => \App\Http\Middleware\ResolveOperator::class,
    ]);
})
```

## Flujo de login (cookie-based)

1. Front llama `GET /sanctum/csrf-cookie`. Recibe cookie `XSRF-TOKEN`.
2. Front llama `POST /login` con credenciales y header `X-XSRF-TOKEN`.
3. Back valida, hace `Auth::login($user)`, devuelve 204.
4. El navegador guarda la cookie de sesión.
5. Front llama `GET /api/auth/me` → recibe usuario + permisos + operadores.

**El front siempre con `withCredentials: true`** en Axios. Sin eso, no manda cookies.

## Cómo proteger una ruta

```php
Route::middleware(['auth:sanctum', 'permission:manifest.create'])
    ->post('/manifests', [ManifestController::class, 'store']);
```

Combinable:

```php
Route::middleware(['auth:sanctum', 'operator', 'permission:manifest.create|manifest.draft'])
    ->post('/manifests', [...]);
```

`permission:a|b` = al menos uno. `permission:a,b` = todos.

## Cómo chequear permiso en código

Solo cuando no se puede resolver en la ruta (lógica condicional dentro de un service):

```php
if (! $user->can('manifest.approve')) {
    return ['error' => 'forbidden'];
}
```

**Nunca chequear por nombre de rol en lógica de negocio**:

```php
// MAL — frágil, los nombres cambian, no son contractuales
if ($user->hasRole('Gerente Operativo')) { ... }

// BIEN
if ($user->can('manifest.approve')) { ... }
```

Los roles son colección de permisos para administración. Un cliente puede renombrar "Gerente Operativo" a "Supervisor" sin que se rompa nada — siempre que los permisos del rol no cambien.

## Catálogo de permisos

Vive en `app/Auth/Permissions.php`:

```php
class Permissions {
    public const MANIFEST_CREATE  = 'manifest.create';
    public const MANIFEST_APPROVE = 'manifest.approve';
    public const MANIFEST_EXPORT  = 'manifest.export';
    // ...
}
```

Y en un seeder (`PermissionSeeder`). El seeder es la fuente de verdad operacional — al deployar, corre y crea los permisos que falten. **Nunca crear permisos desde la UI**: la UI asigna permisos a roles, pero el set de permisos disponibles lo define el código.

## Multi-tenant: el operador activo

SANA es multi-tenant. Un usuario puede pertenecer a uno o varios **operadores** (empresas que operan plantas). El contexto activo se elige en el front y se manda como header en cada request.

### Middleware `ResolveOperator`

```php
// app/Http/Middleware/ResolveOperator.php
public function handle(Request $request, Closure $next)
{
    $operatorId = $request->header('X-Operator-Id');
    if (! $operatorId) {
        return response()->json(['code' => 'operator.missing'], 422);
    }

    $user = $request->user();
    $operator = $user->operators()->find($operatorId);
    if (! $operator) {
        return response()->json(['code' => 'operator.forbidden'], 403);
    }

    $request->attributes->set('active_operator', $operator);
    app()->instance('active_operator', $operator);   // para global scope
    return $next($request);
}
```

### Global scope en modelos de dominio

Todo modelo de dominio (`Manifest`, `Transport`, `Generator`, etc.) tiene `operator_id` y aplica un global scope:

```php
// app/Models/Concerns/BelongsToOperator.php
trait BelongsToOperator {
    protected static function bootBelongsToOperator(): void
    {
        static::addGlobalScope('operator', function ($builder) {
            if (app()->has('active_operator')) {
                $builder->where('operator_id', app('active_operator')->id);
            }
        });

        static::creating(function ($model) {
            if (app()->has('active_operator') && ! $model->operator_id) {
                $model->operator_id = app('active_operator')->id;
            }
        });
    }

    public function operator() { return $this->belongsTo(Operator::class); }
}
```

Con esto, `Manifest::all()` devuelve solo los del operador activo, sin que el caller tenga que filtrar.

## Endpoint `/auth/me`

Forma de la respuesta:

```json
{
  "id": 1,
  "name": "Juan Pérez",
  "email": "juan@operadorx.com",
  "permissions": ["manifest.create", "manifest.export", "..."],
  "roles": ["Operario", "..."],
  "operators": [
    {"id": 1, "name": "Operador X"},
    {"id": 2, "name": "Operador Y"}
  ],
  "active_operator_id": 1
}
```

`permissions` es flat (string[]), no anidado. El front lo carga en `permissionsStore`. Los `roles` están solo para mostrar.

## Logout

```php
public function logout(Request $request)
{
    Auth::guard('web')->logout();
    $request->session()->invalidate();
    $request->session()->regenerateToken();
    return response()->noContent();
}
```

No hay `id_token_hint` ni redirecciones a IdP externo. Es session destruction estándar.

## Tests

Patrón estándar:

```php
public function test_user_with_permission_can_create_manifest(): void
{
    $user = User::factory()->create();
    $operator = Operator::factory()->create();
    $user->operators()->attach($operator);
    $user->givePermissionTo('manifest.create');

    $this->actingAs($user)
         ->withHeaders(['X-Operator-Id' => $operator->id])
         ->postJson('/api/manifests', [...])
         ->assertStatus(201);
}
```

## Qué NO hacer

- **No mezclar guards.** Sanctum usa el guard `web` por debajo. No agregar `api` salvo que vayas a usar tokens (otro caso de uso, otro ADR).
- **No chequear permisos por nombre de rol.** Permisos siempre.
- **No persistir el `active_operator` en DB del usuario.** Es contexto de request, no atributo del usuario.
- **No exponer `roles` con sus permisos por la API a usuarios finales.** Solo a admins, en endpoints separados.
- **No usar `Cache::remember` con la clave de permisos hardcodeada** — Spatie ya cachea internamente. Si necesitás invalidar, `php artisan permission:cache-reset`.
- **No crear permisos sueltos**. Cada permiso nuevo: constante en `Permissions.php` + entrada en el seeder + uso en al menos una ruta + test.

## Referencias

- Sanctum docs: https://laravel.com/docs/sanctum
- Spatie permission: https://spatie.be/docs/laravel-permission
- ADR-0002 en `docs/01-disenar/adr/`.
