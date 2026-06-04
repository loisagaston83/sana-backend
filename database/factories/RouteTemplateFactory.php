<?php

namespace Database\Factories;

use App\Models\Operator;
use App\Models\Plant;
use App\Models\RouteTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RouteTemplate>
 *
 * `uuid`/`active` se omiten (auto-gen / default true). operator_id/plant_id NO salen
 * de definition (hijo directo del Operator): se inyectan con inPlant(). `recurrence`
 * semanal (S35).
 */
class RouteTemplateFactory extends Factory
{
    protected $model = RouteTemplate::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => 'Ruta '.fake()->city(),
            'recurrence' => ['freq' => 'weekly', 'days_of_week' => [1, 3, 5]],
        ];
    }

    public function forOperator(Operator $operator): static
    {
        return $this->state(fn (array $attributes): array => [
            'operator_id' => $operator->id,
        ]);
    }

    public function inPlant(Plant $plant): static
    {
        return $this->state(fn (array $attributes): array => [
            'operator_id' => $plant->operator_id,
            'plant_id' => $plant->id,
        ]);
    }

    public function inactive(): static
    {
        return $this->state(fn (array $attributes): array => [
            'active' => false,
        ]);
    }
}
