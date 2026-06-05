<?php

namespace Database\Factories;

use App\Models\Pickup;
use App\Models\PickupCorrection;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PickupCorrection>
 *
 * `status` NO se setea por definition (no fillable): nace 'pending'. pickup_id /
 * requested_by_user_id se inyectan con forPickup()/requestedBy().
 */
class PickupCorrectionFactory extends Factory
{
    protected $model = PickupCorrection::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'field_corrected' => 'declared_weight_kg',
            'old_value' => '10.00',
            'new_value' => '12.50',
            'reason' => fake()->sentence(),
        ];
    }

    public function forPickup(Pickup $pickup): static
    {
        return $this->state(fn (array $attributes): array => [
            'pickup_id' => $pickup->id,
        ]);
    }

    public function requestedBy(User $user): static
    {
        return $this->state(fn (array $attributes): array => [
            'requested_by_user_id' => $user->id,
        ]);
    }
}
