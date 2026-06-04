<?php

namespace Tests\Unit\Logistica;

use App\Exceptions\Logistica\RouteTransitionException;
use App\Models\Driver;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Plant;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Vehicle;
use App\Services\Logistica\RouteService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Unit del RouteService: transiciones y guarda de estado, con el operador bindeado a
 * mano (lo que en runtime hace resolve.operator). Los casos de guarda completos
 * (CAA/compatibilidad) viven en RoutePublishTest a nivel HTTP.
 */
class RouteServiceTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private RouteService $service;

    private Operator $op;

    private Plant $plant;

    private function bindOperator(Operator $op): void
    {
        $row = DB::table('operators')->where('id', $op->id)->first();
        $this->app->instance(Operator::class, $row);
        app(PermissionRegistrar::class)->setPermissionsTeamId($op->id);
    }

    protected function setUp(): void
    {
        parent::setUp();
        // Sin bindear el operador todavía: los factories de fixtures (p. ej.
        // GeneratorSucursalFactory) crean tenants inline que chocarían con un operador
        // ya bindeado. El bind se hace en cada test, DESPUÉS de armar los fixtures.
        $this->op = $this->createOperator('Operador A');
        $this->plant = Plant::factory()->create(['operator_id' => $this->op->id]);
        $this->service = app(RouteService::class);
    }

    private function publishableRoute(): Route
    {
        $driver = Driver::factory()->create(['operator_id' => $this->op->id]);
        $vehicle = Vehicle::factory()->forOperator($this->op)->create();
        $generator = Generator::factory()->forOperator($this->op)->create();
        $suc = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
        $route = Route::factory()->inPlant($this->plant)->create([
            'driver_id' => $driver->id,
            'vehicle_id' => $vehicle->id,
        ]);
        RouteStop::factory()->forRoute($route)->atSucursal($suc)->create(['sequence_order' => 1]);

        return $route;
    }

    #[Test]
    public function publish_marca_published_cuando_es_publicable(): void
    {
        $route = $this->publishableRoute();
        $this->bindOperator($this->op);

        $result = $this->service->publish($route->uuid);

        $this->assertSame(Route::STATUS_PUBLISHED, $result->status);
        $this->assertNotNull($result->published_at);
    }

    #[Test]
    public function update_lanza_locked_si_no_esta_en_draft(): void
    {
        $route = Route::factory()->inPlant($this->plant)->published()->create();
        $this->bindOperator($this->op);

        try {
            $this->service->update($route->uuid, ['notes' => 'x']);
            $this->fail('Se esperaba RouteTransitionException');
        } catch (RouteTransitionException $e) {
            $this->assertSame('route.locked', $e->errorCode);
        }
    }

    #[Test]
    public function publish_lanza_invalid_state_si_ya_esta_publicada(): void
    {
        $route = Route::factory()->inPlant($this->plant)->published()->create();
        $this->bindOperator($this->op);

        try {
            $this->service->publish($route->uuid);
            $this->fail('Se esperaba RouteTransitionException');
        } catch (RouteTransitionException $e) {
            $this->assertSame('route.invalid_state', $e->errorCode);
        }
    }
}
