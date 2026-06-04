<?php

namespace Database\Factories;

use App\Models\GeneratorSucursal;
use App\Models\RouteTemplate;
use App\Models\RouteTemplateStop;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<RouteTemplateStop>
 *
 * operator_id se HEREDA del template padre (N4-padre). template_id y sucursal_id se
 * inyectan con forTemplate() / atSucursal().
 */
class RouteTemplateStopFactory extends Factory
{
    protected $model = RouteTemplateStop::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'sequence_order' => 1,
            'estimated_duration_min' => fake()->numberBetween(10, 45),
        ];
    }

    public function forTemplate(RouteTemplate $template): static
    {
        return $this->state(fn (array $attributes): array => [
            'template_id' => $template->id,
        ]);
    }

    public function atSucursal(GeneratorSucursal $sucursal): static
    {
        return $this->state(fn (array $attributes): array => [
            'sucursal_id' => $sucursal->id,
        ]);
    }
}
