<?php

namespace Tests\Feature\Trazabilidad;

use App\Jobs\GenerateCorrectionPdfJob;
use App\Mail\CorrectionMail;
use App\Models\Generator;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\PickupCorrection;
use App\Models\Plant;
use App\Models\Route;
use App\Models\User;
use App\Services\Trazabilidad\CorrectionPdfRenderer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * F4 — GenerateCorrectionPdfJob (SANA-4, US5). Renderiza el PDF hijo (renderer fake),
 * lo sube al disco, persiste pdf_url y envía el email al responsable que firmó.
 */
class GenerateCorrectionPdfJobTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private function fakeRenderer(): CorrectionPdfRenderer
    {
        return new class implements CorrectionPdfRenderer
        {
            public function render(PickupCorrection $correction): string
            {
                return '%PDF-1.4 correccion fake';
            }
        };
    }

    private function approvedCorrection(Operator $op): PickupCorrection
    {
        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        $route = Route::factory()->inPlant($plant)->published()->create(['scheduled_at' => now()->toDateString()]);
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
        $responsible = GeneratorResponsible::factory()->create(['sucursal_id' => $sucursal->id, 'email' => 'firma@gen.test']);

        $this->app->instance(Operator::class, $op);
        $pickup = Pickup::factory()->forRoute($route)->inSucursal($sucursal)->signedBy($responsible)->completed()->create();
        $this->app->forgetInstance(Operator::class);

        $requester = User::factory()->create();
        $approver = User::factory()->create();
        $correction = PickupCorrection::factory()->forPickup($pickup)->requestedBy($requester)->create();
        $correction->approve($approver->id);

        return $correction->fresh();
    }

    #[Test]
    public function genera_el_pdf_hijo_persiste_url_y_envia_email(): void
    {
        Storage::fake();
        Mail::fake();
        $op = $this->createOperator('Operador A');
        $correction = $this->approvedCorrection($op);

        (new GenerateCorrectionPdfJob($correction))->handle($this->fakeRenderer());

        $fresh = $correction->fresh();
        $this->assertSame("correcciones/{$fresh->uuid}.pdf", $fresh->pdf_url);
        Storage::assertExists($fresh->pdf_url);
        Mail::assertQueued(CorrectionMail::class);
    }
}
