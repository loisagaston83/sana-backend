<?php

namespace Database\Factories;

use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GeneratorSucursal>
 *
 * `uuid` se omite (auto-gen vía HasUuid). `active` se omite (default true). El
 * operator_id NO se setea: lo HEREDA del Generator padre vía N4-padre. El
 * generator_id apunta a un Generator válido creado inline (con su propio operator).
 */
class GeneratorSucursalFactory extends Factory
{
    protected $model = GeneratorSucursal::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $operator = Operator::create([
            'business_name' => fake()->company(),
            'cuit' => '30-'.fake()->unique()->numerify('########').'-0',
        ]);

        $generator = Generator::create([
            'operator_id' => $operator->id,
            'business_name' => fake()->company(),
            'cuit' => '30-'.fake()->unique()->numerify('########').'-0',
            'category' => 'hospital',
            'size' => 'medium',
            'sector' => 'private',
        ]);

        return [
            'generator_id' => $generator->id,
            // operator_id omitido a propósito: se hereda del Generator padre (N4-padre).
            'alias' => 'Sede '.fake()->city(),
            'address_street' => fake()->streetName(),
            'address_number' => (string) fake()->numberBetween(1, 9999),
            'address_apartment' => fake()->optional()->secondaryAddress(),
            'address_city' => fake()->city(),
            'address_province' => fake()->state(),
            'address_postal_code' => fake()->postcode(),
            'latitude' => fake()->latitude(-55, -22),
            'longitude' => fake()->longitude(-73, -53),
            'business_hours' => ['mon' => '8-17', 'sat' => 'cerrado'],
            'jurisdiction' => fake()->randomElement(['nacional', 'baires_provincia', 'caba', 'larioja', 'otro']),
        ];
    }
}
