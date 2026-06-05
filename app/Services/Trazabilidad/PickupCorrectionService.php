<?php

namespace App\Services\Trazabilidad;

use App\Exceptions\Trazabilidad\PickupCorrectionException;
use App\Jobs\GenerateCorrectionPdfJob;
use App\Models\Pickup;
use App\Models\PickupCorrection;
use App\Models\User;

/**
 * PickupCorrectionService (SANA-4, F4) — correcciones post-firma de un Pickup inmutable.
 *
 * El original NUNCA se modifica (Art. V): la corrección es un registro aparte que, al
 * aprobarse, genera un PDF hijo encadenado. SEGREGACIÓN DE FUNCIONES: la decide un
 * Administrativo DISTINTO del que la registró (approved_by != requested_by → 409). Solo
 * se decide en estado pending (→ 409 correction.invalid_state).
 */
class PickupCorrectionService
{
    /**
     * Registra una corrección (estado pending). El pickup se resuelve en el operador
     * activo (global scope → 404 si es de otro operador).
     *
     * @param  array<string, mixed>  $data  payload validado (CreateCorrectionRequest)
     */
    public function create(string $pickupUuid, array $data, User $user): PickupCorrection
    {
        $pickup = Pickup::where('uuid', $pickupUuid)->firstOrFail();

        $correction = $pickup->corrections()->create([
            'field_corrected' => $data['field_corrected'],
            'old_value' => $data['old_value'],
            'new_value' => $data['new_value'],
            'reason' => $data['reason'],
            'requested_by_user_id' => $user->id,
        ]);

        // refresh(): status nace del default DB ('pending'), no del insert → se relee.
        return $correction->refresh();
    }

    /**
     * Aprueba o rechaza una corrección pendiente. Debe decidirla un usuario distinto del
     * solicitante (segregación). Si se aprueba, dispara el PDF hijo encadenado.
     */
    public function decide(string $correctionUuid, string $decision, User $user): PickupCorrection
    {
        $correction = PickupCorrection::where('uuid', $correctionUuid)->firstOrFail();

        // El pickup debe ser visible en el operador activo (la corrección no tiene scope).
        abort_unless(Pickup::whereKey($correction->pickup_id)->exists(), 404);

        if (! $correction->isPending()) {
            throw PickupCorrectionException::invalidState();
        }

        if ((int) $correction->requested_by_user_id === $user->id) {
            throw PickupCorrectionException::sameUser();
        }

        if ($decision === PickupCorrection::STATUS_APPROVED) {
            $correction->approve($user->id);
            GenerateCorrectionPdfJob::dispatch($correction);
        } else {
            $correction->reject($user->id);
        }

        return $correction->refresh();
    }
}
