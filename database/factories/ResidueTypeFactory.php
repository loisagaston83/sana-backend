<?php

namespace Database\Factories;

use App\Models\ResidueType;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ResidueType>
 *
 * `uuid` se omite a propósito: lo genera el hook HasUuid en creating.
 * `active` se omite: defaultea a true en la migración.
 */
class ResidueTypeFactory extends Factory
{
    protected $model = ResidueType::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'code' => 'RT-'.fake()->unique()->numerify('######'),
            'name' => fake()->words(2, true),
            'description' => fake()->sentence(),
            'color_code' => fake()->hexColor(),
            'hazard_class' => fake()->randomElement(['H3', 'H4.1', 'H6.2', null]),
        ];
    }

    /** Estado: catálogo dado de baja lógica (active = false). */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'active' => false,
        ]);
    }
}
