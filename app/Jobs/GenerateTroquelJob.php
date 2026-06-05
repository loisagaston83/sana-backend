<?php

namespace App\Jobs;

use App\Models\Pickup;
use App\Models\PickupCodeSequence;
use App\Services\Trazabilidad\TroquelRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * GenerateTroquelJob (SANA-4, F5) — genera el troquel digital de un Pickup completado:
 *
 *  1. Asigna el código TRQ-YYMMDD-NNNN con LOCK PESIMISTA sobre pickup_code_sequences
 *     (dos jobs concurrentes no asignan el mismo correlativo). Se asigna ANTES de
 *     renderizar y se REUSA en reintentos (no se reasigna).
 *  2. Renderiza el PDF (DomPDF vía TroquelRenderer, ADR-0027).
 *  3. Calcula SHA-256 sobre los bytes finales del PDF (S29).
 *  4. Sube el PDF al disco de archivos (S3 en prod) y persiste code/hash/url.
 *  5. Despacha el email al responsable que firmó (canal obligatorio, Art. V).
 *
 * 3 reintentos con backoff (DomPDF/S3/email pueden fallar transitoriamente).
 */
class GenerateTroquelJob implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    /** @var array<int, int> backoff en segundos entre reintentos */
    public array $backoff = [30, 120, 300];

    public function __construct(public Pickup $pickup) {}

    public function handle(TroquelRenderer $renderer): void
    {
        $pickup = $this->pickup->fresh();

        // Idempotencia ante reintentos: el TRQ se asigna una sola vez; si el job ya lo
        // había asignado (p. ej. falló al subir a S3), se reusa el mismo código.
        $code = $pickup->code ?? $this->assignTroquelCode($pickup);

        $pdf = $renderer->render($pickup->fresh());
        $hash = hash('sha256', $pdf);

        $path = "troqueles/{$code}.pdf";
        Storage::put($path, $pdf);

        $pickup->forceFill([
            'signature_hash' => $hash,
            'troquel_pdf_url' => $path,
        ])->save();

        SendTroquelEmailJob::dispatch($pickup->fresh());
    }

    /**
     * Asigna el correlativo TRQ del día del operador bajo lock pesimista. El timestamp
     * del servidor manda (no el de captura) para evitar manipulación.
     */
    private function assignTroquelCode(Pickup $pickup): string
    {
        return DB::transaction(function () use ($pickup) {
            $date = Carbon::now()->toDateString();
            $table = (new PickupCodeSequence)->getTable();

            // Garantiza la fila del correlativo sin pisar una concurrente (PK compuesta).
            DB::table($table)->insertOrIgnore([
                'operator_id' => $pickup->operator_id,
                'date' => $date,
                'last_sequence' => 0,
            ]);

            // Lock pesimista sobre la fila del día → dos jobs no asignan el mismo TRQ.
            $row = DB::table($table)
                ->where('operator_id', $pickup->operator_id)
                ->where('date', $date)
                ->lockForUpdate()
                ->first();

            $next = $row->last_sequence + 1;
            DB::table($table)
                ->where('operator_id', $pickup->operator_id)
                ->where('date', $date)
                ->update(['last_sequence' => $next]);

            $code = sprintf('TRQ-%s-%04d', Carbon::now()->format('ymd'), $next);
            $pickup->forceFill(['code' => $code])->save();

            return $code;
        });
    }
}
