<?php

namespace App\Services\Planta;

use App\Exceptions\Planta\ReceptionException;
use App\Models\Pickup;
use App\Models\Reception;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * ReceptionService (SANA-5) — recepción en planta y reconciliación de peso.
 *
 * Dos acciones (D-SANA5-2): `open` vincula el Pickup completado y copia el peso declarado;
 * `reconcile` registra el peso real, calcula la discrepancia (signed) y aplica los umbrales.
 * Sin segregación (D-SANA5-1): el mismo Operador puede abrir y reconciliar. El scoping por
 * operador lo provee el global scope de BelongsToOperator (no se filtra a mano).
 */
class ReceptionService
{
    /** Umbral de flag de discrepancia: |pct| > 5% queda señalada (D-SANA5-3, P40). */
    public const DISCREPANCY_FLAG_PCT = 5.0;

    /** Umbral de confirmación: |pct| > 15% exige nota del operario para reconciliar. */
    public const DISCREPANCY_CONFIRM_PCT = 15.0;

    /**
     * Abre la recepción de un Pickup completado: vincula y copia el peso declarado (suma de
     * los ítems). Idempotente por pickup (la FK es unique): reabrir devuelve la existente.
     *
     * @param  array<string, mixed>  $data  payload validado (OpenReceptionRequest)
     * @return array{0: Reception, 1: bool} [reception, created]
     */
    public function open(array $data): array
    {
        $pickup = Pickup::where('uuid', $data['pickup_uuid'])->with(['items', 'route'])->firstOrFail();

        if (! $pickup->isCompleted()) {
            throw ReceptionException::pickupNotCompleted();
        }

        $existing = Reception::where('pickup_id', $pickup->id)->first();
        if ($existing !== null) {
            return [$existing, false];
        }

        $reception = Reception::create([
            'pickup_id' => $pickup->id,
            // La planta destino sale de la ruta del Pickup (el Operador no elige planta).
            'plant_id' => $pickup->route->plant_id,
            'declared_weight_kg' => (float) $pickup->items->sum('declared_weight_kg'),
            'pickup_tag_code' => $data['pickup_tag_code'],
        ]);

        return [$reception->refresh(), true];
    }

    /**
     * Reconcilia: registra el peso real, calcula discrepancy_pct (signed) y discrepancy_flagged
     * por umbrales, exige nota si supera el umbral de confirmación, y sella received_at.
     *
     * @param  array<string, mixed>  $data  payload validado (ReconcileReceptionRequest)
     */
    public function reconcile(string $uuid, array $data, User $user): Reception
    {
        $reception = Reception::where('uuid', $uuid)->firstOrFail();

        if ($reception->isReconciled()) {
            throw ReceptionException::alreadyReconciled();
        }

        $declared = (float) $reception->declared_weight_kg;
        $received = (float) $data['received_weight_kg'];
        $pct = $declared > 0 ? round((($received - $declared) / $declared) * 100, 2) : 0.0;
        $flagged = abs($pct) > self::DISCREPANCY_FLAG_PCT;
        $notes = $data['discrepancy_notes'] ?? null;

        if (abs($pct) > self::DISCREPANCY_CONFIRM_PCT && ($notes === null || trim((string) $notes) === '')) {
            throw ReceptionException::notesRequired();
        }

        return DB::transaction(function () use ($reception, $received, $pct, $flagged, $notes, $user) {
            $reception->forceFill([
                'received_weight_kg' => $received,
                'discrepancy_pct' => $pct,
                'discrepancy_flagged' => $flagged,
                'discrepancy_notes' => $notes,
                'received_by_user_id' => $user->id,
                'received_at' => now(),
            ])->save();

            return $reception->refresh();
        });
    }

    /**
     * Recepciones del operador activo, más recientes primero.
     *
     * @return Collection<int, Reception>
     */
    public function listForActiveOperator(): Collection
    {
        return Reception::with(['pickup.sucursal', 'plant'])
            ->latest()
            ->get();
    }

    public function find(string $uuid): Reception
    {
        return Reception::with(['pickup.sucursal', 'plant', 'receivedBy'])
            ->where('uuid', $uuid)
            ->firstOrFail();
    }

    /**
     * Pickups completados del operador SIN recepción (candidatos a recibir). Insumo para
     * que el Operador elija qué Pickup abrir.
     *
     * @return Collection<int, Pickup>
     */
    public function pendingPickups(): Collection
    {
        return Pickup::where('status', Pickup::STATUS_COMPLETED)
            ->whereNotIn('id', Reception::query()->select('pickup_id'))
            ->with(['sucursal', 'items'])
            ->latest('completed_at')
            ->get();
    }
}
