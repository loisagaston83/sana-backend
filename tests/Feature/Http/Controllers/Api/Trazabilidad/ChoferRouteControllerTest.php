<?php

namespace Tests\Feature\Http\Controllers\Api\Trazabilidad;

use App\Auth\Permissions;
use App\Models\Driver;
use App\Models\Generator;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\PickupTag;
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
 * F1 — GET /me/route-today (SANA-4, US1). Contrato chofer-ruta.md: la ruta publicada
 * del día del chofer autenticado con paradas en orden, tipos esperados por sucursal
 * (P60), responsables habilitados, talonario asignado y catálogo de tipos. Cubre el
 * happy path, la authZ (route.view_own), el 404 route.none_today y la own-ness
 * (no ve la ruta de otro chofer).
 */
class ChoferRouteControllerTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid];
    }

    /** Operador + usuario chofer con route.view_own. @return array{0: Operator, 1: User, 2: Driver, 3: Plant} */
    private function choferContext(): array
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'recolector', [Permissions::ROUTE_VIEW_OWN]);
        $driver = Driver::factory()->create(['operator_id' => $op->id, 'user_id' => $user->id]);
        $plant = Plant::factory()->create(['operator_id' => $op->id]);

        return [$op, $user, $driver, $plant];
    }

    /**
     * Crea una sucursal que espera los tipos dados y tiene un responsable activo + uno
     * inactivo (para verificar que solo el activo se ofrece como firmante).
     *
     * @param  array<int, ResidueType>  $residueTypes
     */
    private function sucursalConTipos(Operator $op, array $residueTypes): GeneratorSucursal
    {
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);

        $sucursal->residueTypes()->attach(collect($residueTypes)->pluck('id')->all());

        GeneratorResponsible::factory()->create(['sucursal_id' => $sucursal->id, 'name' => 'Firma Activa']);
        GeneratorResponsible::factory()->inactive()->create(['sucursal_id' => $sucursal->id, 'name' => 'Baja']);

        return $sucursal;
    }

    /** Ruta publicada de hoy asignada al chofer, con dos paradas (orden 2 y 1). */
    private function publishedRouteToday(Operator $op, Driver $driver, Plant $plant): Route
    {
        $vehicle = Vehicle::factory()->forOperator($op)->create();
        $route = Route::factory()->inPlant($plant)->published()->create([
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
            'scheduled_at' => now()->toDateString(),
        ]);

        // Catálogo: 2 tipos activos, esperados por ambas paradas (P60).
        $tipos = [ResidueType::factory()->create(['code' => 'A']), ResidueType::factory()->create(['code' => 'B'])];
        $sucA = $this->sucursalConTipos($op, $tipos);
        $sucB = $this->sucursalConTipos($op, $tipos);
        RouteStop::factory()->forRoute($route)->atSucursal($sucB)->create(['sequence_order' => 2]);
        RouteStop::factory()->forRoute($route)->atSucursal($sucA)->create(['sequence_order' => 1]);

        return $route;
    }

    #[Test]
    public function devuelve_la_ruta_del_dia_con_paradas_en_orden_y_tipos_esperados(): void
    {
        [$op, $user, $driver, $plant] = $this->choferContext();
        $route = $this->publishedRouteToday($op, $driver, $plant);
        PickupTag::factory()->forOperator($op)->assignedTo($driver)->create(['code' => 'OP-A-0001']);

        $resp = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/route-today', $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.route.uuid', $route->uuid)
            ->assertJsonPath('data.route.status', 'published')
            ->assertJsonPath('data.route.stops.0.sequence_order', 1)
            ->assertJsonPath('data.route.stops.1.sequence_order', 2);

        // Tipos esperados de la primera parada (P60) y solo el responsable activo.
        $resp->assertJsonCount(2, 'data.route.stops.0.sucursal.expected_residue_types')
            ->assertJsonCount(1, 'data.route.stops.0.sucursal.responsibles')
            ->assertJsonPath('data.route.stops.0.sucursal.responsibles.0.name', 'Firma Activa');

        // Talonario asignado + catálogo de tipos.
        $resp->assertJsonPath('data.pickup_tags.0.code', 'OP-A-0001')
            ->assertJsonCount(2, 'data.residue_types');
    }

    #[Test]
    public function requiere_permiso_route_view_own(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'sin-permiso', []);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/route-today', $this->header($op))
            ->assertForbidden();
    }

    #[Test]
    public function sin_ruta_asignada_para_hoy_devuelve_404_none_today(): void
    {
        [$op, $user] = $this->choferContext();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/route-today', $this->header($op))
            ->assertStatus(404)
            ->assertJsonPath('code', 'route.none_today');
    }

    #[Test]
    public function no_ve_la_ruta_de_otro_chofer_del_mismo_operador(): void
    {
        [$op, $user, $driver, $plant] = $this->choferContext();

        // Ruta publicada de hoy pero asignada a OTRO chofer del mismo operador.
        $otroDriver = Driver::factory()->create(['operator_id' => $op->id, 'user_id' => User::factory()->create()->id]);
        $this->publishedRouteToday($op, $otroDriver, $plant);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/route-today', $this->header($op))
            ->assertStatus(404)
            ->assertJsonPath('code', 'route.none_today');
    }

    #[Test]
    public function una_ruta_en_borrador_no_se_considera_ruta_del_dia(): void
    {
        [$op, $user, $driver, $plant] = $this->choferContext();

        // Ruta de hoy del chofer pero en draft (no publicada) → no se entrega.
        Route::factory()->inPlant($plant)->create([
            'driver_id' => $driver->id,
            'scheduled_at' => now()->toDateString(),
        ]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/route-today', $this->header($op))
            ->assertStatus(404)
            ->assertJsonPath('code', 'route.none_today');
    }
}
