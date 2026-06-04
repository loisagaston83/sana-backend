<?php

namespace Tests\Feature\Logistica;

use App\Models\Plant;
use App\Models\Route;
use App\Models\RouteTemplate;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Comando routes:materialize (ADR-0024). Genera rutas draft desde las plantillas
 * activas; idempotente en corridas sucesivas.
 */
class RoutesMaterializeCommandTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-06-15')->startOfWeek()); // lunes
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(null);
        parent::tearDown();
    }

    #[Test]
    public function genera_rutas_y_es_idempotente(): void
    {
        $op = $this->createOperator('Operador A');
        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        RouteTemplate::factory()->inPlant($plant)->create([
            'recurrence' => ['freq' => 'weekly', 'days_of_week' => [1]],
        ]);

        $this->artisan('routes:materialize')->assertExitCode(0);
        $this->assertSame(3, Route::withoutGlobalScope('operator')->count());

        // Segunda corrida: sin duplicados.
        $this->artisan('routes:materialize')->assertExitCode(0);
        $this->assertSame(3, Route::withoutGlobalScope('operator')->count());
    }
}
