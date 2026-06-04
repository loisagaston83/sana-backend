<?php

namespace Tests\Feature\Logistica;

use App\Auth\Permissions;
use App\Models\Driver;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Plant;
use App\Models\ResidueType;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Transición de publicación (SANA-3, US1, ADR-0023). Cubre el happy path, cada rama
 * de la guarda (FR-005), el estado inválido y el cierre.
 */
class RoutePublishTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private const PERMS = [
        Permissions::ROUTE_VIEW,
        Permissions::ROUTE_CREATE,
        Permissions::ROUTE_UPDATE,
        Permissions::ROUTE_PUBLISH,
        Permissions::ROUTE_CLOSE,
    ];

    /** @return array{0: Operator, 1: User, 2: Plant} */
    private function context(): array
    {
        $op = $this->createOperator('Operador A');
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, 'admin', self::PERMS);
        $plant = Plant::factory()->create(['operator_id' => $op->id]);

        return [$op, $admin, $plant];
    }

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid];
    }

    /**
     * Ruta draft con chofer, vehículo y una parada — publicable salvo que un test la
     * sabotee. Devuelve refs para tocar CAA/residuos.
     *
     * @return array{route: Route, driver: Driver, vehicle: Vehicle, generator: Generator}
     */
    private function publishable(Operator $op, Plant $plant): array
    {
        $driver = Driver::factory()->create(['operator_id' => $op->id]);
        $vehicle = Vehicle::factory()->forOperator($op)->create();
        $generator = Generator::factory()->forOperator($op)->create();
        $suc = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
        $route = Route::factory()->inPlant($plant)->create([
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
        ]);
        RouteStop::factory()->forRoute($route)->atSucursal($suc)->create(['sequence_order' => 1]);

        return compact('route', 'driver', 'vehicle', 'generator');
    }

    #[Test]
    public function publish_happy_path(): void
    {
        [$op, $admin, $plant] = $this->context();
        $route = $this->publishable($op, $plant)['route'];

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/routes/{$route->uuid}/publish", [], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.status', 'published');

        $this->assertNotNull($route->fresh()->published_at);
    }

    #[Test]
    public function publish_registra_auditoria_de_la_transicion(): void
    {
        [$op, $admin, $plant] = $this->context();
        $route = $this->publishable($op, $plant)['route'];

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/routes/{$route->uuid}/publish", [], $this->header($op))
            ->assertOk();

        // owen-it audita el cambio de status (Constitución Art. IV / ADR-0015).
        $this->assertDatabaseHas('audits', [
            'auditable_id' => $route->id,
            'event' => 'updated',
        ]);
    }

    #[Test]
    public function publish_rechaza_sin_paradas(): void
    {
        [$op, $admin, $plant] = $this->context();
        $driver = Driver::factory()->create(['operator_id' => $op->id]);
        $vehicle = Vehicle::factory()->forOperator($op)->create();
        $route = Route::factory()->inPlant($plant)->create(['driver_id' => $driver->id, 'vehicle_id' => $vehicle->id]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/routes/{$route->uuid}/publish", [], $this->header($op))
            ->assertStatus(422)
            ->assertJsonPath('code', 'route.no_stops');
    }

    #[Test]
    public function publish_rechaza_sin_asignacion(): void
    {
        [$op, $admin, $plant] = $this->context();
        $generator = Generator::factory()->forOperator($op)->create();
        $suc = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
        $route = Route::factory()->inPlant($plant)->create(); // sin driver/vehicle
        RouteStop::factory()->forRoute($route)->atSucursal($suc)->create(['sequence_order' => 1]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/routes/{$route->uuid}/publish", [], $this->header($op))
            ->assertStatus(422)
            ->assertJsonPath('code', 'route.missing_assignment');
    }

    #[Test]
    public function publish_rechaza_caa_operador_vencido(): void
    {
        [$op, $admin, $plant] = $this->context();
        $route = $this->publishable($op, $plant)['route'];
        Operator::where('id', $op->id)->update(['caa_expires_at' => now()->subDay()->toDateString()]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/routes/{$route->uuid}/publish", [], $this->header($op))
            ->assertStatus(422)
            ->assertJsonPath('code', 'route.caa_expired');
    }

    #[Test]
    public function publish_rechaza_caa_generador_vencido(): void
    {
        [$op, $admin, $plant] = $this->context();
        $data = $this->publishable($op, $plant);
        Generator::where('id', $data['generator']->id)->update(['caa_expires_at' => now()->subDay()->toDateString()]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/routes/{$data['route']->uuid}/publish", [], $this->header($op))
            ->assertStatus(422)
            ->assertJsonPath('code', 'route.caa_expired');
    }

    #[Test]
    public function publish_rechaza_residuo_incompatible(): void
    {
        [$op, $admin, $plant] = $this->context();
        $data = $this->publishable($op, $plant);
        // El vehículo transporta un tipo que la planta destino NO trata.
        $residue = ResidueType::factory()->create();
        $data['vehicle']->residueTypes()->attach($residue->id);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/routes/{$data['route']->uuid}/publish", [], $this->header($op))
            ->assertStatus(422)
            ->assertJsonPath('code', 'route.incompatible_residue');
    }

    #[Test]
    public function publish_rechaza_estado_invalido(): void
    {
        [$op, $admin, $plant] = $this->context();
        $route = Route::factory()->inPlant($plant)->published()->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/routes/{$route->uuid}/publish", [], $this->header($op))
            ->assertStatus(409)
            ->assertJsonPath('code', 'route.invalid_state');
    }

    #[Test]
    public function publish_requiere_permiso(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'sinpublish', [Permissions::ROUTE_VIEW]);
        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        $route = Route::factory()->inPlant($plant)->create();

        $this->actingAs($user, 'sanctum')
            ->postJson("/api/v1/routes/{$route->uuid}/publish", [], $this->header($op))
            ->assertStatus(403);
    }

    #[Test]
    public function close_cierra_ruta_completada(): void
    {
        [$op, $admin, $plant] = $this->context();
        $route = Route::factory()->inPlant($plant)->completed()->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/routes/{$route->uuid}/close", [], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.status', 'closed');
    }

    #[Test]
    public function close_rechaza_ruta_en_draft(): void
    {
        [$op, $admin, $plant] = $this->context();
        $route = Route::factory()->inPlant($plant)->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/routes/{$route->uuid}/close", [], $this->header($op))
            ->assertStatus(409)
            ->assertJsonPath('code', 'route.invalid_state');
    }
}
