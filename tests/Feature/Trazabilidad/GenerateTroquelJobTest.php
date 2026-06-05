<?php

namespace Tests\Feature\Trazabilidad;

use App\Jobs\GenerateTroquelJob;
use App\Jobs\SendTroquelEmailJob;
use App\Models\Generator;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\Plant;
use App\Models\Route;
use App\Services\Trazabilidad\TroquelRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * F5 — GenerateTroquelJob (SANA-4, US2). Asigna el TRQ con lock pesimista, renderiza el
 * PDF (renderer fake, sin depender de DomPDF), calcula SHA-256, lo sube al disco y
 * despacha el email. Verifica el correlativo, la reutilización del TRQ en reintentos y
 * que dos pickups obtienen códigos distintos y crecientes.
 */
class GenerateTroquelJobTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private const FAKE_PDF = '%PDF-1.4 troquel fake';

    private function fakeRenderer(): TroquelRenderer
    {
        return new class implements TroquelRenderer
        {
            public function render(Pickup $pickup): string
            {
                return '%PDF-1.4 troquel fake';
            }
        };
    }

    private function completedPickup(Operator $op): Pickup
    {
        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        $route = Route::factory()->inPlant($plant)->published()->create(['scheduled_at' => now()->toDateString()]);
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
        $responsible = GeneratorResponsible::factory()->create(['sucursal_id' => $sucursal->id]);

        return Pickup::factory()
            ->forRoute($route)
            ->inSucursal($sucursal)
            ->signedBy($responsible)
            ->completed()
            ->create();
    }

    #[Test]
    public function asigna_trq_calcula_hash_sube_pdf_y_despacha_email(): void
    {
        Storage::fake();
        Queue::fake();
        $op = $this->createOperator('Operador A');
        $pickup = $this->completedPickup($op);

        (new GenerateTroquelJob($pickup))->handle($this->fakeRenderer());

        $fresh = $pickup->fresh();
        $this->assertMatchesRegularExpression('/^TRQ-\d{6}-0001$/', $fresh->code, 'TRQ correlativo del día');
        $this->assertSame(hash('sha256', self::FAKE_PDF), $fresh->signature_hash, 'hash SHA-256 sobre los bytes del PDF');
        $this->assertSame("troqueles/{$fresh->code}.pdf", $fresh->troquel_pdf_url);

        Storage::assertExists("troqueles/{$fresh->code}.pdf");
        $this->assertDatabaseHas('pickup_code_sequences', ['operator_id' => $op->id, 'last_sequence' => 1]);
        Queue::assertPushed(SendTroquelEmailJob::class);
    }

    #[Test]
    public function un_reintento_reusa_el_trq_no_lo_reasigna(): void
    {
        Storage::fake();
        Queue::fake();
        $op = $this->createOperator('Operador A');
        $pickup = $this->completedPickup($op);

        (new GenerateTroquelJob($pickup))->handle($this->fakeRenderer());
        $codeAfterFirst = $pickup->fresh()->code;

        // Segundo intento (p. ej. tras fallo de S3): mismo TRQ, secuencia NO incrementa.
        (new GenerateTroquelJob($pickup->fresh()))->handle($this->fakeRenderer());

        $this->assertSame($codeAfterFirst, $pickup->fresh()->code, 'el TRQ se reusa en reintentos');
        $this->assertDatabaseHas('pickup_code_sequences', ['operator_id' => $op->id, 'last_sequence' => 1]);
    }

    #[Test]
    public function dos_pickups_obtienen_trq_distintos_y_crecientes(): void
    {
        Storage::fake();
        Queue::fake();
        $op = $this->createOperator('Operador A');
        $p1 = $this->completedPickup($op);
        $p2 = $this->completedPickup($op);

        (new GenerateTroquelJob($p1))->handle($this->fakeRenderer());
        (new GenerateTroquelJob($p2))->handle($this->fakeRenderer());

        $this->assertStringEndsWith('-0001', $p1->fresh()->code);
        $this->assertStringEndsWith('-0002', $p2->fresh()->code);
        $this->assertDatabaseHas('pickup_code_sequences', ['operator_id' => $op->id, 'last_sequence' => 2]);
    }
}
