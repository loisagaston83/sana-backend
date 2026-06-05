<?php

namespace App\Services\Trazabilidad;

use App\Exceptions\Trazabilidad\PickupSyncException;
use App\Jobs\GenerateTroquelJob;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\Pickup;
use App\Models\PickupTag;
use App\Models\ResidueType;
use App\Models\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * PickupSyncService (SANA-4, F2) — sincroniza un pickup completado capturado offline.
 *
 * IDEMPOTENTE por `uuid` de cliente (ADR-0007): el mismo uuid reenviado devuelve el
 * registro existente (no duplica). Un completado cuyo payload DIFIERE → 409 inmutable
 * (Art. V). Valida la etiqueta del talonario (tag_used / tag_invalid) y el CAA
 * (caa_expired). Al completar, asigna la etiqueta y despacha GenerateTroquelJob (el
 * código TRQ se asigna en el servidor con lock pesimista, nunca offline).
 */
class PickupSyncService
{
    /**
     * @param  array<string, mixed>  $data  payload validado (SyncPickupRequest)
     * @return array{0: Pickup, 1: bool} [pickup, created] — created=false si fue idempotente
     */
    public function sync(array $data): array
    {
        $existing = Pickup::where('uuid', $data['uuid'])->first();

        if ($existing !== null) {
            return [$this->resolveIdempotent($existing, $data), false];
        }

        $route = Route::where('uuid', $data['route_uuid'])->firstOrFail();
        $sucursal = GeneratorSucursal::where('uuid', $data['sucursal_uuid'])->firstOrFail();
        $responsible = GeneratorResponsible::where('uuid', $data['responsible_uuid'])->firstOrFail();

        $this->assertCaaVigente($sucursal);

        $tag = $this->resolveTag($data['tag_code']);

        $pickup = DB::transaction(function () use ($data, $route, $sucursal, $responsible, $tag) {
            $pickup = Pickup::create([
                'uuid' => $data['uuid'],
                'route_id' => $route->id,
                'sucursal_id' => $sucursal->id,
                'responsible_id' => $responsible->id,
                'arrived_at' => $data['arrived_at'],
                'arrived_lat' => $data['arrived_lat'] ?? null,
                'arrived_lng' => $data['arrived_lng'] ?? null,
                'completed_at' => $data['completed_at'],
                'completed_lat' => $data['completed_lat'] ?? null,
                'completed_lng' => $data['completed_lng'] ?? null,
                'signature_data' => $data['signature_data'],
            ]);

            foreach ($data['items'] as $item) {
                $pickup->items()->create([
                    'uuid' => $item['uuid'],
                    'residue_type_id' => ResidueType::where('uuid', $item['residue_type_uuid'])->value('id'),
                    'bag_count' => $item['bag_count'],
                    'declared_weight_kg' => $item['declared_weight_kg'],
                ]);
            }

            $tag->markUsed($pickup->id);
            $pickup->complete();

            return $pickup;
        });

        // El troquel (TRQ + hash + PDF→S3 + email) se genera asíncrono (F5).
        GenerateTroquelJob::dispatch($pickup);

        return [$pickup->refresh(), true];
    }

    /**
     * Re-envío del mismo uuid: idempotente si el payload coincide (mismo cierre);
     * si difiere y el pickup ya es inmutable → 409 (Art. V).
     *
     * @param  array<string, mixed>  $data
     */
    private function resolveIdempotent(Pickup $existing, array $data): Pickup
    {
        if ($existing->isImmutable()) {
            $sameCapture = $existing->completed_at !== null
                && $existing->completed_at->equalTo(Carbon::parse($data['completed_at']));

            if (! $sameCapture) {
                throw PickupSyncException::immutable();
            }
        }

        return $existing;
    }

    /** Resuelve la etiqueta del talonario en el operador activo y valida su estado. */
    private function resolveTag(string $code): PickupTag
    {
        $tag = PickupTag::where('code', $code)->first();

        if ($tag === null) {
            throw PickupSyncException::tagInvalid();
        }

        if ($tag->isUsed()) {
            throw PickupSyncException::tagUsed();
        }

        return $tag;
    }

    /**
     * El CAA del generador no debe estar vencido (bloquea la operación). El CAA del
     * operador se valida en la guarda de publicación de SANA-3 (RouteService), por lo
     * que acá alcanza con revalidar el del generador al momento del retiro.
     */
    private function assertCaaVigente(GeneratorSucursal $sucursal): void
    {
        $caa = $sucursal->generator?->caa_expires_at;

        if ($caa !== null && Carbon::parse($caa)->lt(Carbon::now()->startOfDay())) {
            throw PickupSyncException::caaExpired('generador');
        }
    }
}
