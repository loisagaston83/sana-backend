<?php

namespace Database\Factories;

use App\Models\Generator;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<GeneratorResponsible>
 *
 * `uuid` se omite (auto-gen vía HasUuid). `active` se omite (default true). El
 * operator_id NO se setea: lo HEREDA de la Sucursal padre vía N4-padre. El
 * sucursal_id apunta a una GeneratorSucursal válida creada inline (con su propia
 * cadena Operator → Generator → Sucursal).
 */
class GeneratorResponsibleFactory extends Factory
{
    protected $model = GeneratorResponsible::class;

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

        $sucursal = GeneratorSucursal::create([
            'generator_id' => $generator->id,
            'alias' => 'Sede '.fake()->city(),
            'address_street' => fake()->streetName(),
            'address_number' => (string) fake()->numberBetween(1, 9999),
            'address_city' => fake()->city(),
            'address_province' => fake()->state(),
            'address_postal_code' => fake()->postcode(),
            'latitude' => fake()->latitude(-55, -22),
            'longitude' => fake()->longitude(-73, -53),
            'jurisdiction' => 'baires_provincia',
        ]);

        return [
            'sucursal_id' => $sucursal->id,
            // operator_id omitido a propósito: se hereda de la Sucursal padre (N4-padre).
            'name' => fake()->name(),
            'dni' => (string) fake()->numberBetween(20000000, 45000000),
            'role' => fake()->optional()->jobTitle(),
            'phone' => fake()->optional()->phoneNumber(),
            'email' => fake()->optional()->safeEmail(),
        ];
    }

    /** Estado: responsable dado de baja lógica (active = false). */
    public function inactive(): static
    {
        return $this->state(fn (array $attributes) => [
            'active' => false,
        ]);
    }
}
