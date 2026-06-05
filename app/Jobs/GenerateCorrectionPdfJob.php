<?php

namespace App\Jobs;

use App\Mail\CorrectionMail;
use App\Models\PickupCorrection;
use App\Services\Trazabilidad\CorrectionPdfRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * GenerateCorrectionPdfJob (SANA-4, F4) — genera el PDF HIJO de una corrección aprobada:
 * lo renderiza (DomPDF vía CorrectionPdfRenderer, encadenado al troquel original), lo
 * sube al disco y persiste `pdf_url`. Luego envía por email el original + la corrección
 * al responsable que firmó. Idempotente ante reintentos: reusa el mismo path por uuid.
 */
class GenerateCorrectionPdfJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [30, 120, 300];

    public function __construct(public PickupCorrection $correction) {}

    public function handle(CorrectionPdfRenderer $renderer): void
    {
        $correction = $this->correction->fresh();

        $pdf = $renderer->render($correction);
        $path = "correcciones/{$correction->uuid}.pdf";
        Storage::put($path, $pdf);

        $correction->forceFill(['pdf_url' => $path])->save();

        $email = $correction->pickup?->responsible?->email;
        if ($email !== null) {
            Mail::to($email)->queue(new CorrectionMail($correction->fresh()));
        }
    }
}
