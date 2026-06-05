<?php

namespace Database\Factories;

use App\Models\Pickup;
use App\Models\PickupItem;
use App\Models\ResidueType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PickupItem>
 *
 * `uuid` fillable (cliente); se omite por default. pickup_id/residue_type_id se
 * inyectan con forPickup()/ofResidueType().
 */
class PickupItemFactory extends Factory
{
    protected $model = PickupItem::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'bag_count' => fake()->numberBetween(1, 10),
            'declared_weight_kg' => fake()->randomFloat(2, 0.5, 50),
            'notes' => null,
        ];
    }

    public function forPickup(Pickup $pickup): static
    {
        return $this->state(fn (array $attributes): array => [
            'pickup_id' => $pickup->id,
        ]);
    }

    public function ofResidueType(ResidueType $residueType): static
    {
        return $this->state(fn (array $attributes): array => [
            'residue_type_id' => $residueType->id,
        ]);
    }
}
