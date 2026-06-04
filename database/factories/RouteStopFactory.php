<?php

namespace Database\Factories;

use App\Models\GeneratorSucursal;
use App\Models\Route;
use App\Models\RouteStop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RouteStop>
 *
 * `uuid` se omite (auto-gen). operator_id NO se setea: lo HEREDA de la route padre
 * (N4-padre). route_id y sucursal_id se inyectan con forRoute() / atSucursal().
 */
class RouteStopFactory extends Factory
{
    protected $model = RouteStop::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // route_id / sucursal_id se inyectan con forRoute() / atSucursal().
            'sequence_order' => 1,
            'estimated_duration_min' => fake()->numberBetween(10, 45),
        ];
    }

    public function forRoute(Route $route): static
    {
        return $this->state(fn (array $attributes): array => [
            'route_id' => $route->id,
        ]);
    }

    public function atSucursal(GeneratorSucursal $sucursal): static
    {
        return $this->state(fn (array $attributes): array => [
            'sucursal_id' => $sucursal->id,
        ]);
    }
}
