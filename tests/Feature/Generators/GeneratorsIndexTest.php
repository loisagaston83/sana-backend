<?php

namespace Tests\Feature\Generators;

use App\Auth\Permissions;
use App\Models\Generator;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * GET /api/v1/generators (U-1a) — lista los generadores del operador activo
 * (X-Operator-Id). Vive en el grupo auth:sanctum + resolve.operator y exige el
 * permiso generator.view via can: (Gate::authorize -> honra Gate::before del
 * super-admin, ADR-0020/0015).
 *
 * A diferencia de Users (membresia M:N con status en el pivot), el aislamiento
 * de Generators es por operator_id DIRECTO + el global scope de BelongsToOperator:
 * todos los generadores del operador activo se listan, sin filtro de status.
 *
 * Cada item usa GeneratorResource liviano y plano (decision P1): exactamente
 * { uuid, business_name, cuit, category, size, sector, status }. Sin satelites,
 * sin conteos, sin paginacion.
 *
 * RED de TDD: la ruta /generators todavia NO esta registrada -> el happy path
 * falla por 404 (feature ausente), no por guard ni setup roto. Driver = SQLite
 * :memory: (phpunit.xml).
 */
class GeneratorsIndexTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    /**
     * Crea un Administrativo con generator.view, miembro activo de $op. Devuelve el User.
     */
    private function makeAdminWithGeneratorView(Operator $op): User
    {
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, 'admin', [Permissions::GENERATOR_VIEW]);

        return $admin;
    }

    /**
     * Super-admin GLOBAL (clon del helper de UsersIndexTest). El rol es global
     * (team_id=null); la asignacion se ancla a un operador cualquiera (pivot NOT NULL).
     */
    private function makeSuperAdmin(): User
    {
        $registrar = app(PermissionRegistrar::class);
        $user = User::factory()->create();

        $prev = $registrar->getPermissionsTeamId();

        $registrar->setPermissionsTeamId(null);
        $role = Role::findOrCreate('super-admin');

        $anchor = $this->createOperator('Operador ancla');
        $registrar->setPermissionsTeamId($anchor->id);
        $user->assignRole($role);

        $registrar->setPermissionsTeamId($prev);

        return $user;
    }

    /**
     * Crea un Generator anclado al operador, con overrides opcionales (business_name,
     * status, etc.). Ejercita la GeneratorFactory + forOperator() (C1).
     *
     * @param  array<string, mixed>  $overrides
     */
    private function makeGenerator(Operator $op, array $overrides = []): Generator
    {
        return Generator::factory()->forOperator($op)->create($overrides);
    }

    #[Test]
    public function index_lista_generadores_del_operador_activo(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithGeneratorView($op);
        $this->makeGenerator($op, ['business_name' => 'Alfa Salud']);
        $this->makeGenerator($op, ['business_name' => 'Beta Clinica']);
        $this->makeGenerator($op, ['business_name' => 'Gamma Lab']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/generators', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['uuid', 'business_name', 'cuit', 'category', 'size', 'sector', 'status']]]);

        // Resource plano: exactamente 7 claves, sin satelites ni conteos.
        $item = $response->json('data.0');
        $this->assertEqualsCanonicalizing(
            ['uuid', 'business_name', 'cuit', 'category', 'size', 'sector', 'status'],
            array_keys($item)
        );
    }

    #[Test]
    public function index_aisla_por_tenant(): void
    {
        $opA = $this->createOperator('Operador A');
        $opB = $this->createOperator('Operador B');
        $admin = $this->makeAdminWithGeneratorView($opA);

        $this->makeGenerator($opA, ['business_name' => 'De A']);
        $delB = $this->makeGenerator($opB, ['business_name' => 'De B']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/generators', ['X-Operator-Id' => $opA->uuid]);

        $response->assertOk();
        $uuids = collect($response->json('data'))->pluck('uuid');
        $this->assertFalse($uuids->contains($delB->uuid), 'el generador de B NO debe aparecer en el index de A');
    }

    #[Test]
    public function index_ordena_por_business_name(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithGeneratorView($op);
        // Insercion en orden NO alfabetico a proposito.
        $this->makeGenerator($op, ['business_name' => 'Zeta']);
        $this->makeGenerator($op, ['business_name' => 'Alfa']);
        $this->makeGenerator($op, ['business_name' => 'Medio']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/generators', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk();
        $nombres = collect($response->json('data'))->pluck('business_name')->all();
        $this->assertSame(['Alfa', 'Medio', 'Zeta'], $nombres, 'el index debe ordenar por business_name asc');
    }

    #[Test]
    public function index_serializa_todos_los_estados(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithGeneratorView($op);
        $this->makeGenerator($op, ['business_name' => 'En prospecto', 'status' => 'prospect']);
        $this->makeGenerator($op, ['business_name' => 'Activo', 'status' => 'active']);
        $this->makeGenerator($op, ['business_name' => 'Suspendido', 'status' => 'suspended']);
        $this->makeGenerator($op, ['business_name' => 'Inactivo', 'status' => 'inactive']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/generators', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()->assertJsonCount(4, 'data');
        $estados = collect($response->json('data'))->pluck('status')->all();
        $this->assertEqualsCanonicalizing(
            ['prospect', 'active', 'suspended', 'inactive'],
            $estados,
            'el index lista todos los estados, sin filtrar por status'
        );
    }

    #[Test]
    public function index_requiere_permiso_generator_view(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        // Rol sin generator.view (Recolector).
        $this->assignRoleInOperator($user, $op, 'Recolector', [Permissions::ROUTE_VIEW_OWN]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/generators', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function index_super_admin_pasa_authz(): void
    {
        // can:generator.view va por Gate::authorize -> Gate::before concede al
        // super-admin (ADR-0020/0015). Se siembra membresia activa SOLO en este test
        // para superar la capa de tenancy (resolve.operator).
        $super = $this->makeSuperAdmin();
        $op = $this->createOperator('Operador SA');
        $this->addMembership($super, $op, 'active');

        $this->actingAs($super, 'sanctum')
            ->getJson('/api/v1/generators', ['X-Operator-Id' => $op->uuid])
            ->assertOk();
    }

    #[Test]
    public function index_sin_header_operator_devuelve_400(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/generators')
            ->assertStatus(400);
    }

    #[Test]
    public function index_sin_membresia_activa_devuelve_403(): void
    {
        $user = User::factory()->create();
        $op = $this->createOperator('Sin membresia');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/generators', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function index_sin_autenticacion_devuelve_401(): void
    {
        $op = $this->createOperator();

        $this->getJson('/api/v1/generators', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(401);
    }
}
