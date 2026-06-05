<?php

namespace Database\Factories;

use App\Models\Pickup;
use App\Models\Plant;
use App\Models\Reception;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Reception>
 *
 * `uuid` se autogenera (HasUuid, server-side). operator_id/pickup_id se inyectan con
 * forPickup(); plant con inPlant(). `received_at` null = abierta; reconciled() la sella.
 */
class ReceptionFactory extends Factory
{
    protected $model = Reception::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'declared_weight_kg' => 100.00,
            'pickup_tag_code' => fake()->bothify('TRQ-######-####'),
        ];
    }

    /** Ancla operator_id + pickup_id desde un Pickup (coherente con su operador). */
    public function forPickup(Pickup $pickup): static
    {
        return $this->state(fn (array $attributes): array => [
            'operator_id' => $pickup->operator_id,
            'pickup_id' => $pickup->id,
        ]);
    }

    public function inPlant(Plant $plant): static
    {
        return $this->state(fn (array $attributes): array => [
            'plant_id' => $plant->id,
        ]);
    }

    /** Recepción ya reconciliada (pesada y sellada). */
    public function reconciled(float $receivedKg = 100.00): static
    {
        return $this->afterCreating(function (Reception $reception) use ($receivedKg): void {
            $declared = (float) $reception->declared_weight_kg;
            $pct = $declared > 0 ? round((($receivedKg - $declared) / $declared) * 100, 2) : 0.0;
            $reception->forceFill([
                'received_weight_kg' => $receivedKg,
                'discrepancy_pct' => $pct,
                'discrepancy_flagged' => abs($pct) > 5.0,
                'received_at' => now(),
            ])->save();
        });
    }
}
