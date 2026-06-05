<?php

namespace Database\Factories;

use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\Pickup;
use App\Models\Route;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Pickup>
 *
 * `uuid` se omite por default (auto-gen), pero ES fillable: pasar uuid explícito para
 * simular el del cliente. operator_id/route_id/sucursal_id se inyectan con forRoute()/
 * inSucursal(). `status` NO se setea por definition (no fillable): nace 'pending'; los
 * estados terminales se fuerzan vía afterCreating (completed()/cancelled()).
 */
class PickupFactory extends Factory
{
    protected $model = Pickup::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'arrived_at' => now()->subHour(),
            'arrived_lat' => -34.6037000,
            'arrived_lng' => -58.3816000,
            'completed_at' => now(),
            'completed_lat' => -34.6037000,
            'completed_lng' => -58.3816000,
            'signature_data' => null,
        ];
    }

    /** Ancla operator_id + route_id de forma coherente desde una Route. */
    public function forRoute(Route $route): static
    {
        return $this->state(fn (array $attributes): array => [
            'operator_id' => $route->operator_id,
            'route_id' => $route->id,
        ]);
    }

    public function inSucursal(GeneratorSucursal $sucursal): static
    {
        return $this->state(fn (array $attributes): array => [
            'sucursal_id' => $sucursal->id,
        ]);
    }

    public function signedBy(GeneratorResponsible $responsible): static
    {
        return $this->state(fn (array $attributes): array => [
            'responsible_id' => $responsible->id,
        ]);
    }

    public function completed(): static
    {
        return $this->afterCreating(fn (Pickup $pickup) => $pickup->forceFill([
            'status' => Pickup::STATUS_COMPLETED,
        ])->save());
    }

    public function cancelled(string $reason = 'sucursal_closed'): static
    {
        return $this->afterCreating(fn (Pickup $pickup) => $pickup->forceFill([
            'status' => Pickup::STATUS_CANCELLED,
            'cancellation_reason' => $reason,
            'completed_at' => null,
        ])->save());
    }
}
