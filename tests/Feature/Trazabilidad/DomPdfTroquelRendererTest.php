<?php

namespace Tests\Feature\Trazabilidad;

use App\Models\Generator;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\Plant;
use App\Models\ResidueType;
use App\Models\Route;
use App\Services\Trazabilidad\TroquelRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Smoke test de la implementación REAL del renderer (DomPDF, ADR-0027): valida que la
 * plantilla Blade `trazabilidad.troquel` se renderiza a un PDF sin romper (CSS
 * compatible, relaciones cargadas). No corre en el job (ese usa un fake), por eso se
 * cubre acá explícitamente. Requiere barryvdh/laravel-dompdf instalado.
 */
class DomPdfTroquelRendererTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    #[Test]
    public function renderiza_la_plantilla_del_troquel_a_un_pdf(): void
    {
        $op = $this->createOperator('Operador A');
        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        $route = Route::factory()->inPlant($plant)->published()->create(['scheduled_at' => now()->toDateString()]);
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
        $responsible = GeneratorResponsible::factory()->create(['sucursal_id' => $sucursal->id]);
        $residueType = ResidueType::factory()->create(['code' => 'A']);

        $this->app->instance(Operator::class, $op);

        $pickup = Pickup::factory()->forRoute($route)->inSucursal($sucursal)->signedBy($responsible)->completed()->create();
        $pickup->items()->create([
            'residue_type_id' => $residueType->id,
            'bag_count' => 3,
            'declared_weight_kg' => 5.5,
        ]);
        $pickup->forceFill(['code' => 'TRQ-260605-0001', 'signature_hash' => str_repeat('a', 64)])->save();

        $pdf = app(TroquelRenderer::class)->render($pickup->fresh());

        $this->assertStringStartsWith('%PDF', $pdf, 'el renderer real debe producir un PDF válido');
        $this->assertGreaterThan(800, strlen($pdf), 'el PDF debe tener contenido');
    }
}
