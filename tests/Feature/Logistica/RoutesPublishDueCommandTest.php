<?php

namespace Tests\Feature\Logistica;

use App\Models\Driver;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Plant;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Comando routes:publish-due (ADR-0024 / US3). Publica las rutas draft dentro de la
 * ventana de 24h; deja en draft las de fecha lejana y las no publicables (FR-016).
 */
class RoutesPublishDueCommandTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private Operator $op;

    private Plant $plant;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-06-15')->startOfWeek()); // lunes
        $this->op = $this->createOperator('Operador A');
        $this->plant = Plant::factory()->create(['operator_id' => $this->op->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(null);
        parent::tearDown();
    }

    private function draftRoute(string $scheduledAt, bool $withAssignmentAndStop = true): Route
    {
        $attrs = ['scheduled_at' => $scheduledAt];

        if ($withAssignmentAndStop) {
            $attrs['driver_id'] = Driver::factory()->create(['operator_id' => $this->op->id])->id;
            $attrs['vehicle_id'] = Vehicle::factory()->forOperator($this->op)->create()->id;
        }

        $route = Route::factory()->inPlant($this->plant)->create($attrs);

        if ($withAssignmentAndStop) {
            $generator = Generator::factory()->forOperator($this->op)->create();
            $suc = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
            RouteStop::factory()->forRoute($route)->atSucursal($suc)->create(['sequence_order' => 1]);
        }

        return $route;
    }

    #[Test]
    public function publica_las_rutas_dentro_de_la_ventana(): void
    {
        $manana = Carbon::today()->addDay()->toDateString();
        $route = $this->draftRoute($manana);

        $this->artisan('routes:publish-due')->assertExitCode(0);

        $this->assertSame('published', $route->fresh()->status);
        $this->assertNotNull($route->fresh()->published_at);
    }

    #[Test]
    public function no_publica_rutas_de_fecha_lejana(): void
    {
        $enCincoDias = Carbon::today()->addDays(5)->toDateString();
        $route = $this->draftRoute($enCincoDias);

        $this->artisan('routes:publish-due')->assertExitCode(0);

        $this->assertSame('draft', $route->fresh()->status);
    }

    #[Test]
    public function deja_en_draft_las_no_publicables(): void
    {
        // Dentro de la ventana pero sin chofer/vehículo ni paradas → no publicable.
        $manana = Carbon::today()->addDay()->toDateString();
        $route = $this->draftRoute($manana, withAssignmentAndStop: false);

        $this->artisan('routes:publish-due')->assertExitCode(0);

        $this->assertSame('draft', $route->fresh()->status);
    }
}
