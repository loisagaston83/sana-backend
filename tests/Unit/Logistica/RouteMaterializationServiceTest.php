<?php

namespace Tests\Unit\Logistica;

use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Plant;
use App\Models\Route;
use App\Models\RouteTemplate;
use App\Models\RouteTemplateStop;
use App\Services\Logistica\RouteMaterializationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Unit del RouteMaterializationService (ADR-0024). Corre en semántica de consola (sin
 * operador bindeado). Con recurrencia lunes ([1]) y horizonte 14, desde un lunes se
 * generan 3 rutas (día 0, 7, 14).
 */
class RouteMaterializationServiceTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private RouteMaterializationService $service;

    private Operator $op;

    private Plant $plant;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-06-15')->startOfWeek()); // un lunes
        $this->service = app(RouteMaterializationService::class);
        $this->op = $this->createOperator('Operador A');
        $this->plant = Plant::factory()->create(['operator_id' => $this->op->id]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(null);
        parent::tearDown();
    }

    private function weeklyTemplate(array $days = [1], bool $withStop = true): RouteTemplate
    {
        $template = RouteTemplate::factory()->inPlant($this->plant)->create([
            'recurrence' => ['freq' => 'weekly', 'days_of_week' => $days],
        ]);

        if ($withStop) {
            $generator = Generator::factory()->forOperator($this->op)->create();
            $suc = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
            RouteTemplateStop::factory()->forTemplate($template)->atSucursal($suc)->create(['sequence_order' => 1]);
        }

        return $template;
    }

    #[Test]
    public function materializa_rutas_para_los_dias_que_matchean(): void
    {
        $template = $this->weeklyTemplate([1]); // lunes

        $created = $this->service->materialize();

        $this->assertSame(3, $created); // día 0, 7, 14
        $this->assertSame(3, Route::withoutGlobalScope('operator')->where('template_id', $template->id)->count());
        $this->assertSame('draft', Route::withoutGlobalScope('operator')->first()->status);
    }

    #[Test]
    public function es_idempotente(): void
    {
        $this->weeklyTemplate([1]);

        $this->service->materialize();
        $segunda = $this->service->materialize();

        $this->assertSame(0, $segunda);
        $this->assertSame(3, Route::withoutGlobalScope('operator')->count());
    }

    #[Test]
    public function plantilla_inactiva_no_genera(): void
    {
        RouteTemplate::factory()->inPlant($this->plant)->inactive()->create([
            'recurrence' => ['freq' => 'weekly', 'days_of_week' => [1]],
        ]);

        $this->assertSame(0, $this->service->materialize());
    }

    #[Test]
    public function copia_las_paradas_del_template(): void
    {
        $this->weeklyTemplate([1]);

        $this->service->materialize();

        $route = Route::withoutGlobalScope('operator')->with('stops')->first();
        $this->assertCount(1, $route->stops);
    }

    #[Test]
    public function materialize_template_solo_genera_para_la_plantilla_dada(): void
    {
        $a = $this->weeklyTemplate([1]); // lunes
        $b = $this->weeklyTemplate([1]); // lunes, no debe tocarse

        // fresh(): la factory omite `active` (default de DB), el modelo en memoria no lo
        // trae hidratado. Los callers reales (service) siempre pasan `active` seteado.
        $created = $this->service->materializeTemplate($a->fresh());

        $this->assertSame(3, $created);
        $this->assertSame(3, Route::withoutGlobalScope('operator')->where('template_id', $a->id)->count());
        $this->assertSame(0, Route::withoutGlobalScope('operator')->where('template_id', $b->id)->count());
    }

    #[Test]
    public function materialize_template_inactiva_no_genera(): void
    {
        // El batch filtra activas; el camino eager llama directo, así que la guarda
        // de inactividad vive en el propio método (ADR-0030).
        $template = RouteTemplate::factory()->inPlant($this->plant)->inactive()->create([
            'recurrence' => ['freq' => 'weekly', 'days_of_week' => [1]],
        ]);

        $this->assertSame(0, $this->service->materializeTemplate($template));
        $this->assertSame(0, Route::withoutGlobalScope('operator')->count());
    }
}
