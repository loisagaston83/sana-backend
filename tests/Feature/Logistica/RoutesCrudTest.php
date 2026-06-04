<?php

namespace Tests\Feature\Logistica;

use App\Auth\Permissions;
use App\Models\Driver;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Plant;
use App\Models\Route;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * CRUD de rutas (SANA-3, US1) bajo auth:sanctum + resolve.operator. Cubre alta,
 * detalle, edición, baja, aislamiento multi-tenant, permisos y el bloqueo de edición
 * fuera de draft (route.locked).
 */
class RoutesCrudTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private const ROUTE_PERMS = [
        Permissions::ROUTE_VIEW,
        Permissions::ROUTE_CREATE,
        Permissions::ROUTE_UPDATE,
        Permissions::ROUTE_DELETE,
        Permissions::ROUTE_PUBLISH,
        Permissions::ROUTE_CLOSE,
    ];

    /** @return array{0: Operator, 1: User, 2: Plant} */
    private function context(): array
    {
        $op = $this->createOperator('Operador A');
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, 'admin', self::ROUTE_PERMS);
        $plant = Plant::factory()->create(['operator_id' => $op->id]);

        return [$op, $admin, $plant];
    }

    private function sucursal(Operator $op): GeneratorSucursal
    {
        $generator = Generator::factory()->forOperator($op)->create();

        return GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
    }

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid];
    }

    #[Test]
    public function store_crea_ruta_en_draft_con_paradas(): void
    {
        [$op, $admin, $plant] = $this->context();
        $driver = Driver::factory()->create(['operator_id' => $op->id]);
        $vehicle = Vehicle::factory()->forOperator($op)->create();
        $suc = $this->sucursal($op);

        $response = $this->actingAs($admin, 'sanctum')->postJson('/api/v1/routes', [
            'plant_uuid' => $plant->uuid,
            'driver_uuid' => $driver->uuid,
            'vehicle_uuid' => $vehicle->uuid,
            'scheduled_at' => '2026-07-01',
            'stops' => [
                ['sucursal_uuid' => $suc->uuid, 'sequence_order' => 1],
            ],
        ], $this->header($op));

        $response->assertCreated()
            ->assertJsonPath('data.status', 'draft')
            ->assertJsonPath('data.plant.uuid', $plant->uuid)
            ->assertJsonCount(1, 'data.stops');

        $this->assertDatabaseHas('routes', ['operator_id' => $op->id, 'status' => 'draft']);
    }

    #[Test]
    public function store_rechaza_plant_de_otro_operador(): void
    {
        [$op, $admin] = $this->context();
        $otraPlanta = Plant::factory()->create(); // operador inline distinto

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/routes', [
            'plant_uuid' => $otraPlanta->uuid,
            'scheduled_at' => '2026-07-01',
        ], $this->header($op))->assertStatus(422);
    }

    #[Test]
    public function show_devuelve_404_para_ruta_de_otro_operador(): void
    {
        [$op, $admin] = $this->context();
        $opB = $this->createOperator('Operador B');
        $plantB = Plant::factory()->create(['operator_id' => $opB->id]);
        $rutaB = Route::factory()->inPlant($plantB)->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/routes/{$rutaB->uuid}", $this->header($op))
            ->assertStatus(404);
    }

    #[Test]
    public function index_aisla_por_tenant(): void
    {
        [$op, $admin, $plant] = $this->context();
        Route::factory()->inPlant($plant)->create();

        $opB = $this->createOperator('Operador B');
        $plantB = Plant::factory()->create(['operator_id' => $opB->id]);
        $rutaB = Route::factory()->inPlant($plantB)->create();

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/routes', $this->header($op));

        $response->assertOk()->assertJsonCount(1, 'data');
        $uuids = collect($response->json('data'))->pluck('uuid');
        $this->assertFalse($uuids->contains($rutaB->uuid));
    }

    #[Test]
    public function update_edita_ruta_en_draft(): void
    {
        [$op, $admin, $plant] = $this->context();
        $ruta = Route::factory()->inPlant($plant)->create();
        $driver = Driver::factory()->create(['operator_id' => $op->id]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/routes/{$ruta->uuid}", ['driver_uuid' => $driver->uuid], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.driver.uuid', $driver->uuid);
    }

    #[Test]
    public function update_bloquea_ruta_publicada(): void
    {
        [$op, $admin, $plant] = $this->context();
        $ruta = Route::factory()->inPlant($plant)->published()->create();

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/routes/{$ruta->uuid}", ['notes' => 'cambio'], $this->header($op))
            ->assertStatus(422)
            ->assertJsonPath('code', 'route.locked');
    }

    #[Test]
    public function destroy_baja_ruta_en_draft(): void
    {
        [$op, $admin, $plant] = $this->context();
        $ruta = Route::factory()->inPlant($plant)->create();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/routes/{$ruta->uuid}", [], $this->header($op))
            ->assertOk();

        $this->assertSoftDeleted('routes', ['id' => $ruta->id]);
    }

    #[Test]
    public function index_requiere_permiso_route_view(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'Recolector', [Permissions::ROUTE_VIEW_OWN]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/routes', $this->header($op))
            ->assertStatus(403);
    }

    #[Test]
    public function index_sin_autenticacion_devuelve_401(): void
    {
        $op = $this->createOperator('Operador A');

        $this->getJson('/api/v1/routes', $this->header($op))->assertStatus(401);
    }
}
