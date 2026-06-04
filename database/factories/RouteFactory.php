<?php

namespace Database\Factories;

use App\Models\Operator;
use App\Models\Plant;
use App\Models\Route;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Route>
 *
 * `uuid` se omite (auto-gen). `status` NO se setea por definition (no es fillable):
 * nace 'draft' (default DB). operator_id/plant_id NO salen de definition (hijo directo
 * del Operator): se inyectan con inPlant() para mantenerlos coherentes. Los estados
 * publicado/etc. se fuerzan vía afterCreating (status no es asignable en masa).
 */
class RouteFactory extends Factory
{
    protected $model = Route::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // operator_id / plant_id se inyectan con inPlant() / forOperator().
            'scheduled_at' => fake()->dateTimeBetween('+2 days', '+15 days')->format('Y-m-d'),
        ];
    }

    /** Ancla la ruta a un Operator (sin plant: usar cuando plant_id se pasa aparte). */
    public function forOperator(Operator $operator): static
    {
        return $this->state(fn (array $attributes): array => [
            'operator_id' => $operator->id,
        ]);
    }

    /** Ancla operator_id + plant_id de forma coherente desde una Plant. */
    public function inPlant(Plant $plant): static
    {
        return $this->state(fn (array $attributes): array => [
            'operator_id' => $plant->operator_id,
            'plant_id' => $plant->id,
        ]);
    }

    public function published(): static
    {
        return $this->afterCreating(fn (Route $route) => $route->forceFill([
            'status' => Route::STATUS_PUBLISHED,
            'published_at' => now(),
        ])->save());
    }

    public function inProgress(): static
    {
        return $this->afterCreating(fn (Route $route) => $route->forceFill([
            'status' => Route::STATUS_IN_PROGRESS,
            'published_at' => now(),
            'started_at' => now(),
        ])->save());
    }

    public function completed(): static
    {
        return $this->afterCreating(fn (Route $route) => $route->forceFill([
            'status' => Route::STATUS_COMPLETED,
            'published_at' => now(),
            'started_at' => now(),
            'completed_at' => now(),
        ])->save());
    }
}
