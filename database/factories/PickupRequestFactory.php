<?php

namespace Database\Factories;

use App\Models\GeneratorSucursal;
use App\Models\PickupRequest;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PickupRequest>
 *
 * `uuid` se omite (auto-gen). `status` NO se setea (default 'pending'). operator_id +
 * sucursal_id se inyectan de forma coherente con atSucursal().
 */
class PickupRequestFactory extends Factory
{
    protected $model = PickupRequest::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'urgency' => 'normal',
            'preferred_window' => fake()->optional()->randomElement(['8-12', '14-17']),
        ];
    }

    /** Ancla operator_id + sucursal_id de forma coherente desde una Sucursal. */
    public function atSucursal(GeneratorSucursal $sucursal): static
    {
        return $this->state(fn (array $attributes): array => [
            'operator_id' => $sucursal->operator_id,
            'sucursal_id' => $sucursal->id,
        ]);
    }

    public function urgent(): static
    {
        return $this->state(fn (array $attributes): array => [
            'urgency' => 'urgent',
        ]);
    }
}
