<?php

namespace Tests\Feature\Plants;

use App\Auth\Permissions;
use App\Models\Operator;
use App\Models\Plant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * GET /api/v1/plants (U-1a) — lista las plantas de tratamiento del operador activo
 * (X-Operator-Id). Vive en el grupo auth:sanctum + resolve.operator y exige el
 * permiso plant.view via can: (Gate::authorize -> honra Gate::before del
 * super-admin, ADR-0020/0015).
 *
 * Igual que los otros verticales, el aislamiento es por operator_id DIRECTO + el
 * global scope de BelongsToOperator: todas las plantas del operador activo se
 * listan. Plant usa `active` boolean (no enum status): el index las lista todas,
 * activas e inactivas.
 *
 * Cada item usa PlantResource liviano y plano: exactamente { uuid, name,
 * address_city, address_province, active }. Sin address_street/number, lat/long ni
 * residueTypes (van al detalle), sin paginacion. Orden por name asc.
 *
 * Las plantas se crean con PlantFactory + override operator_id: el closure de
 * operator_id NO se evalua al overridearlo, asi que NO crea operator huerfano.
 *
 * RED de TDD: la ruta /plants todavia NO esta registrada -> el happy path falla por
 * 404 (feature ausente), no por guard ni setup roto. Driver = SQLite :memory:.
 */
class PlantsIndexTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    /**
     * Crea un Administrativo con plant.view, miembro activo de $op. Devuelve el User.
     */
    private function makeAdminWithPlantView(Operator $op): User
    {
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, 'admin', [Permissions::PLANT_VIEW]);

        return $admin;
    }

    /**
     * Super-admin GLOBAL (clon del helper de VehiclesIndexTest).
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
     * Crea una Plant anclada al operador. PlantFactory: el closure de operator_id NO
     * se evalua al overridearlo, asi que no crea operator huerfano.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function makePlant(Operator $op, array $overrides = []): Plant
    {
        return Plant::factory()->create(array_merge(['operator_id' => $op->id], $overrides));
    }

    #[Test]
    public function index_lista_plantas_del_operador_activo(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithPlantView($op);
        $this->makePlant($op, ['name' => 'Planta Alfa']);
        $this->makePlant($op, ['name' => 'Planta Beta']);
        $this->makePlant($op, ['name' => 'Planta Gamma']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/plants', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['uuid', 'name', 'address_city', 'address_province', 'active']]]);

        // Resource plano: exactamente 5 claves, sin address_street/number/lat/long.
        $item = $response->json('data.0');
        $this->assertEqualsCanonicalizing(
            ['uuid', 'name', 'address_city', 'address_province', 'active'],
            array_keys($item)
        );
    }

    #[Test]
    public function index_aisla_por_tenant(): void
    {
        $opA = $this->createOperator('Operador A');
        $opB = $this->createOperator('Operador B');
        $admin = $this->makeAdminWithPlantView($opA);

        $this->makePlant($opA, ['name' => 'Planta De A']);
        $delB = $this->makePlant($opB, ['name' => 'Planta De B']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/plants', ['X-Operator-Id' => $opA->uuid]);

        $response->assertOk();
        $uuids = collect($response->json('data'))->pluck('uuid');
        $this->assertFalse($uuids->contains($delB->uuid), 'la planta de B NO debe aparecer en el index de A');
    }

    #[Test]
    public function index_ordena_por_name(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithPlantView($op);
        // Insercion en orden NO alfabetico a proposito.
        $this->makePlant($op, ['name' => 'Zeta']);
        $this->makePlant($op, ['name' => 'Alfa']);
        $this->makePlant($op, ['name' => 'Medio']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/plants', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk();
        $nombres = collect($response->json('data'))->pluck('name')->all();
        $this->assertSame(['Alfa', 'Medio', 'Zeta'], $nombres, 'el index debe ordenar por name asc');
    }

    #[Test]
    public function index_serializa_activas_e_inactivas(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithPlantView($op);
        $this->makePlant($op, ['name' => 'Activa', 'active' => true]);
        $this->makePlant($op, ['name' => 'Inactiva', 'active' => false]);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/plants', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()->assertJsonCount(2, 'data');
        $activos = collect($response->json('data'))->pluck('active')->all();
        $this->assertEqualsCanonicalizing(
            [true, false],
            $activos,
            'el index lista plantas activas e inactivas, sin filtrar por active'
        );
    }

    #[Test]
    public function index_requiere_permiso_plant_view(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        // Rol sin plant.view (Recolector).
        $this->assignRoleInOperator($user, $op, 'Recolector', [Permissions::ROUTE_VIEW_OWN]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/plants', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function index_super_admin_pasa_authz(): void
    {
        // can:plant.view va por Gate::authorize -> Gate::before concede al super-admin
        // (ADR-0020/0015). Se siembra membresia activa SOLO en este test para superar
        // la capa de tenancy (resolve.operator).
        $super = $this->makeSuperAdmin();
        $op = $this->createOperator('Operador SA');
        $this->addMembership($super, $op, 'active');

        $this->actingAs($super, 'sanctum')
            ->getJson('/api/v1/plants', ['X-Operator-Id' => $op->uuid])
            ->assertOk();
    }

    #[Test]
    public function index_sin_header_operator_devuelve_400(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/plants')
            ->assertStatus(400);
    }

    #[Test]
    public function index_sin_membresia_activa_devuelve_403(): void
    {
        $user = User::factory()->create();
        $op = $this->createOperator('Sin membresia');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/plants', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function index_sin_autenticacion_devuelve_401(): void
    {
        $op = $this->createOperator();

        $this->getJson('/api/v1/plants', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(401);
    }
}
