<?php

namespace Database\Factories;

use App\Models\Operator;
use App\Models\Plant;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Plant>
 *
 * `uuid` se omite (auto-gen vía HasUuid). `active` se omite (default true en la
 * migración). `operator_id` se crea inline porque Operator no tiene factory; si
 * se usa con un Operator bindeado distinto, BelongsToOperator tirará
 * CrossTenantAssignmentException (usar override de operator_id en ese caso).
 */
class PlantFactory extends Factory
{
    protected $model = Plant::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'operator_id' => fn () => Operator::create([
                'business_name' => fake()->company(),
                'cuit' => '30-'.fake()->unique()->numerify('########').'-0',
            ])->id,
            'name' => 'Planta '.fake()->city(),
            'address_street' => fake()->streetName(),
            'address_number' => (string) fake()->numberBetween(1, 9999),
            'address_city' => fake()->city(),
            'address_province' => fake()->state(),
            // Coordenadas válidas WGS84 (lat -90..90, long -180..180).
            'latitude' => fake()->latitude(-55, -22),
            'longitude' => fake()->longitude(-73, -53),
        ];
    }

    /** Estado: planta pausada operativamente (active = false). */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'active' => false,
        ]);
    }
}
