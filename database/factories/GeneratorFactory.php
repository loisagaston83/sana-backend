<?php

namespace Database\Factories;

use App\Models\Generator;
use App\Models\Operator;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Generator>
 *
 * `uuid` se omite (auto-gen via HasUuid). `status` arranca variado entre los 4
 * valores reales del enum (prospect/active/suspended/inactive) para que las
 * grillas y el Resource ejerciten todos los estados.
 *
 * DIVERGENCIA DELIBERADA vs GeneratorSucursalFactory / GeneratorResponsibleFactory
 * (que fabrican un Operator inline por ser transitivas): el Generator es hijo
 * DIRECTO del Operator. Si esta factory creara un Operator huerfano en cada
 * definition(), el seed de demo ensuciaria la tabla operators. Por eso operator_id
 * NO sale de definition(): debe inyectarse via forOperator(). Un Generator sin
 * operador es invalido -> Generator::factory()->create() "pelado" tira
 * CrossTenantAssignmentException::missingContext en el hook creating de
 * BelongsToOperator (comportamiento buscado, no un bug).
 */
class GeneratorFactory extends Factory
{
    protected $model = Generator::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // operator_id omitido a proposito: se inyecta via forOperator().
            'business_name' => fake()->company(),
            // cuit UNIQUE GLOBAL (idx_generators_cuit): unique() evita colision
            // de seed. Mismo patron que los factories de los satelites.
            'cuit' => '30-'.fake()->unique()->numerify('########').'-0',
            'category' => fake()->randomElement(['hospital', 'clinic', 'lab', 'office', 'pharmacy', 'vet', 'other']),
            'size' => fake()->randomElement(['large', 'medium', 'small']),
            'sector' => fake()->randomElement(['public', 'private']),
            'status' => fake()->randomElement(['prospect', 'active', 'suspended', 'inactive']),
        ];
    }

    /**
     * Ancla el Generator a un Operator concreto. Unica via soportada para crear
     * un Generator con esta factory (definition() no setea operator_id).
     */
    public function forOperator(Operator $operator): static
    {
        return $this->state(fn (array $attributes): array => [
            'operator_id' => $operator->id,
        ]);
    }
}
