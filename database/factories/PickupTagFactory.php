<?php

namespace Database\Factories;

use App\Models\Driver;
use App\Models\Operator;
use App\Models\PickupTag;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PickupTag>
 *
 * operator_id se inyecta con forOperator(). `status` NO se setea por definition
 * (no fillable): nace 'issued'; los estados se fuerzan vía estados afterCreating.
 */
class PickupTagFactory extends Factory
{
    protected $model = PickupTag::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'OP-'.fake()->unique()->numberBetween(1000, 9999),
        ];
    }

    public function forOperator(Operator $operator): static
    {
        return $this->state(fn (array $attributes): array => [
            'operator_id' => $operator->id,
        ]);
    }

    public function assignedTo(Driver $driver): static
    {
        return $this->afterCreating(fn (PickupTag $tag) => $tag->forceFill([
            'status' => PickupTag::STATUS_ASSIGNED,
            'assigned_to_driver_id' => $driver->id,
            'assigned_at' => now(),
        ])->save());
    }
}
