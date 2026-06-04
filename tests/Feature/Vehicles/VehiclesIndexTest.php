<?php

namespace Tests\Feature\Vehicles;

use App\Auth\Permissions;
use App\Models\Operator;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * GET /api/v1/vehicles (U-1a) — lista los vehiculos del operador activo
 * (X-Operator-Id). Vive en el grupo auth:sanctum + resolve.operator y exige el
 * permiso vehicle.view via can: (Gate::authorize -> honra Gate::before del
 * super-admin, ADR-0020/0015).
 *
 * Igual que Generators, el aislamiento es por operator_id DIRECTO + el global scope
 * de BelongsToOperator: todos los vehiculos del operador activo se listan, sin
 * filtro de status.
 *
 * Cada item usa VehicleResource liviano y plano: exactamente { uuid, plate, brand,
 * model, year, vehicle_type, max_capacity_kg, status }. Sin allowed_states/CAA/
 * seguro/VTV/notes (van al detalle), sin paginacion.
 *
 * RED de TDD: la ruta /vehicles todavia NO esta registrada -> el happy path falla
 * por 404 (feature ausente), no por guard ni setup roto. Driver = SQLite :memory:.
 */
class VehiclesIndexTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    /**
     * Crea un Administrativo con vehicle.view, miembro activo de $op. Devuelve el User.
     */
    private function makeAdminWithVehicleView(Operator $op): User
    {
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, 'admin', [Permissions::VEHICLE_VIEW]);

        return $admin;
    }

    /**
     * Super-admin GLOBAL (clon del helper de GeneratorsIndexTest).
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
     * Crea un Vehicle anclado al operador, con overrides opcionales. Ejercita la
     * VehicleFactory + forOperator() (C1).
     *
     * @param  array<string, mixed>  $overrides
     */
    private function makeVehicle(Operator $op, array $overrides = []): Vehicle
    {
        return Vehicle::factory()->forOperator($op)->create($overrides);
    }

    #[Test]
    public function index_lista_vehiculos_del_operador_activo(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithVehicleView($op);
        $this->makeVehicle($op, ['plate' => 'AA100AA']);
        $this->makeVehicle($op, ['plate' => 'BB200BB']);
        $this->makeVehicle($op, ['plate' => 'CC300CC']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/vehicles', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['uuid', 'plate', 'brand', 'model', 'year', 'vehicle_type', 'max_capacity_kg', 'status']]]);

        // Resource plano: exactamente 8 claves, sin allowed_states/CAA/seguro/VTV/notes.
        $item = $response->json('data.0');
        $this->assertEqualsCanonicalizing(
            ['uuid', 'plate', 'brand', 'model', 'year', 'vehicle_type', 'max_capacity_kg', 'status'],
            array_keys($item)
        );
    }

    #[Test]
    public function index_aisla_por_tenant(): void
    {
        $opA = $this->createOperator('Operador A');
        $opB = $this->createOperator('Operador B');
        $admin = $this->makeAdminWithVehicleView($opA);

        $this->makeVehicle($opA, ['plate' => 'AA100AA']);
        $delB = $this->makeVehicle($opB, ['plate' => 'BB200BB']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/vehicles', ['X-Operator-Id' => $opA->uuid]);

        $response->assertOk();
        $uuids = collect($response->json('data'))->pluck('uuid');
        $this->assertFalse($uuids->contains($delB->uuid), 'el vehiculo de B NO debe aparecer en el index de A');
    }

    #[Test]
    public function index_ordena_por_plate(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithVehicleView($op);
        // Insercion en orden NO alfabetico a proposito.
        $this->makeVehicle($op, ['plate' => 'ZZ999ZZ']);
        $this->makeVehicle($op, ['plate' => 'AA111AA']);
        $this->makeVehicle($op, ['plate' => 'MM555MM']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/vehicles', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk();
        $plates = collect($response->json('data'))->pluck('plate')->all();
        $this->assertSame(['AA111AA', 'MM555MM', 'ZZ999ZZ'], $plates, 'el index debe ordenar por plate asc');
    }

    #[Test]
    public function index_serializa_todos_los_estados(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithVehicleView($op);
        $this->makeVehicle($op, ['plate' => 'AA100AA', 'status' => 'active']);
        $this->makeVehicle($op, ['plate' => 'BB200BB', 'status' => 'in_maintenance']);
        $this->makeVehicle($op, ['plate' => 'CC300CC', 'status' => 'retired']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/vehicles', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()->assertJsonCount(3, 'data');
        $estados = collect($response->json('data'))->pluck('status')->all();
        $this->assertEqualsCanonicalizing(
            ['active', 'in_maintenance', 'retired'],
            $estados,
            'el index lista todos los estados, sin filtrar por status'
        );
    }

    #[Test]
    public function index_requiere_permiso_vehicle_view(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        // Rol sin vehicle.view (Recolector).
        $this->assignRoleInOperator($user, $op, 'Recolector', [Permissions::ROUTE_VIEW_OWN]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/vehicles', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function index_super_admin_pasa_authz(): void
    {
        // can:vehicle.view va por Gate::authorize -> Gate::before concede al
        // super-admin (ADR-0020/0015). Se siembra membresia activa SOLO en este test
        // para superar la capa de tenancy (resolve.operator).
        $super = $this->makeSuperAdmin();
        $op = $this->createOperator('Operador SA');
        $this->addMembership($super, $op, 'active');

        $this->actingAs($super, 'sanctum')
            ->getJson('/api/v1/vehicles', ['X-Operator-Id' => $op->uuid])
            ->assertOk();
    }

    #[Test]
    public function index_sin_header_operator_devuelve_400(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/vehicles')
            ->assertStatus(400);
    }

    #[Test]
    public function index_sin_membresia_activa_devuelve_403(): void
    {
        $user = User::factory()->create();
        $op = $this->createOperator('Sin membresia');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/vehicles', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function index_sin_autenticacion_devuelve_401(): void
    {
        $op = $this->createOperator();

        $this->getJson('/api/v1/vehicles', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(401);
    }
}
