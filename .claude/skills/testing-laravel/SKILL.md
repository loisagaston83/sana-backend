---
name: testing-laravel
description: Activar cuando la tarea involucra escribir, ejecutar, o revisar tests del backend Laravel. Cuando el usuario pide tests, dice "agregá tests", "esto necesita test", "el test falla", "cómo testeo X", "factory para Y", o cuando hay que reproducir un bug antes de fixearlo. Cubre tests de feature (HTTP), tests unitarios, factories, mocks y patrones específicos de SANA (auth, multi-tenant).
---

# Skill: Testing Laravel

Stack de testing: PHPUnit (vía `php artisan test`), factories Eloquent, base de datos in-memory con `RefreshDatabase`.

## Qué testear

No todo. Sí:

- **Endpoints que cambian estado del sistema** (POST, PATCH, DELETE). Feature tests.
- **Lógica de negocio en services**, especialmente transiciones de estado y reglas de validación complejas. Unit tests.
- **Validaciones custom** en FormRequests no triviales.
- **Bugfixes**: primero el test que reproduce el bug, después el fix.
- **Permisos y multi-tenant**: que un usuario sin permiso falle con 403; que un usuario de un operador no vea datos de otro.

No vale la pena testear:

- Getters y setters triviales.
- Eloquent en sí mismo.
- Resources que solo serializan.

## Estructura

- `tests/Feature/` — tests HTTP end-to-end (con DB).
- `tests/Unit/` — tests aislados (sin DB cuando se puede).
- `tests/Feature/<Module>/` — agrupar por módulo del dominio.

## Patrón base de un feature test

```php
class ManifestCreationTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_with_permission_creates_manifest(): void
    {
        // Arrange
        $operator = Operator::factory()->create();
        $user = User::factory()
            ->forOperator($operator)
            ->withPermissions(['manifest.create'])
            ->create();

        // Act
        $response = $this->actingAs($user)
            ->withHeaders(['X-Operator-Id' => $operator->id])
            ->postJson('/api/manifests', [
                'generator_id' => Generator::factory()->forOperator($operator)->create()->id,
                'weight_kg' => 12.5,
            ]);

        // Assert
        $response->assertCreated()->assertJsonStructure(['id', 'code', 'status']);
        $this->assertDatabaseHas('manifests', [
            'operator_id' => $operator->id,
            'weight_kg' => 12.5,
        ]);
    }
}
```

## Factories: convenciones SANA

Toda factory de entidad multi-tenant tiene un estado `forOperator`:

```php
class GeneratorFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => $this->faker->company(),
            'operator_id' => Operator::factory(),
            // ...
        ];
    }

    public function forOperator(Operator $operator): static
    {
        return $this->state(fn () => ['operator_id' => $operator->id]);
    }
}
```

UserFactory tiene helpers para auth:

```php
public function forOperator(Operator $operator): static {
    return $this->afterCreating(fn ($u) => $u->operators()->attach($operator));
}

public function withPermissions(array $perms): static {
    return $this->afterCreating(fn ($u) => $u->givePermissionTo($perms));
}

public function withRole(string $role): static {
    return $this->afterCreating(fn ($u) => $u->assignRole($role));
}
```

## Tests obligatorios para una feature de endpoint

Cuando agregás un endpoint, mínimo:

| Caso | Status esperado |
|---|---|
| Usuario autenticado, con permiso, operador correcto, datos válidos | 200/201 |
| Usuario no autenticado | 401 |
| Usuario autenticado sin permiso | 403 |
| Usuario sin header `X-Operator-Id` (si la ruta lo requiere) | 422 |
| Usuario con header de un operador al que no pertenece | 403 |
| Datos inválidos (al menos un caso por regla de validación crítica) | 422 |

## Mocks

Usar mocks solo para servicios externos (HTTP, cola, mail). Para lógica interna, instanciar normalmente.

```php
// HTTP externo
Http::fake([
    'api.externa.com/*' => Http::response(['ok' => true], 200),
]);

// Mail
Mail::fake();
// ...
Mail::assertSent(ManifestApprovedMail::class);

// Queue
Queue::fake();
// ...
Queue::assertPushed(ExportManifestJob::class);
```

## Reglas

- **Un test = un comportamiento.** Si necesitás múltiples asserts del mismo tipo, partilo.
- **Nombre descriptivo en `snake_case`**: `test_user_without_permission_cannot_approve_manifest`. Se lee como spec.
- **Arrange-Act-Assert visible.** Líneas en blanco entre las tres partes.
- **No usar la base de datos real.** `RefreshDatabase` con SQLite in-memory por defecto.
- **No depender de orden de tests.** Cada test crea su propia data.
- **Reproducir bugs con un test antes de fixearlos.** Si no podés escribir el test, no entendiste el bug.

## Comandos

```bash
php artisan test                              # todos
php artisan test --filter ManifestCreation    # uno
php artisan test --parallel                   # rápido si tenés muchos
php artisan test --coverage                   # cobertura (lento)
```

## Qué evitar

- Aserciones múltiples en un mismo test cuando cubren cosas distintas.
- Tests que setean su propia BD a mano sin factories.
- Tests que dependen de la fecha actual sin `travel()` o `Carbon::setTestNow()`.
- `dd()` o `dump()` en tests committeados.
- Comentar tests "porque rompen". Si rompe, se arregla o se borra justificadamente.
