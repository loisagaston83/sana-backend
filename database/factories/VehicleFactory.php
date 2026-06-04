<?php

namespace Database\Factories;

use App\Models\Operator;
use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Vehicle>
 *
 * `uuid` se omite (auto-gen via HasUuid). `vehicle_type` arranca variado entre los
 * 4 valores reales del enum. `status` NO se setea: la columna tiene default 'active'
 * en la migracion, asi que se deja al default DB (no se fuerza). La variedad de
 * estados para grillas/Resource se inyecta con override explicito en seeder/tests.
 *
 * Solo se cargan los campos NOT NULL de la migracion (plate, brand, model, year,
 * vehicle_type, max_capacity_kg). Los nullable (allowed_states, caa_number,
 * caa_expires_at, insurance_expires_at, vtv_expires_at, notes) se omiten.
 *
 * DIVERGENCIA DELIBERADA vs factories transitivas (que fabrican un Operator inline):
 * el Vehicle es hijo DIRECTO del Operator. Si esta factory creara un Operator
 * huerfano en cada definition(), el seed de demo ensuciaria la tabla operators. Por
 * eso operator_id NO sale de definition(): debe inyectarse via forOperator(). Un
 * Vehicle sin operador es invalido -> Vehicle::factory()->create() "pelado" tira
 * CrossTenantAssignmentException::missingContext en el hook creating de
 * BelongsToOperator (comportamiento buscado, no un bug).
 */
class VehicleFactory extends Factory
{
    protected $model = Vehicle::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            // operator_id omitido a proposito: se inyecta via forOperator().
            // plate: el unique de la migracion es (operator_id, plate) scopeado, no
            // global; aun asi unique() por seguridad dentro de una misma corrida de
            // tests (evita colision al sembrar varios vehiculos del mismo operador).
            'plate' => strtoupper(fake()->unique()->bothify('??###??')),
            'brand' => fake()->randomElement(['Ford', 'Mercedes-Benz', 'Iveco', 'Volkswagen', 'Renault', 'Scania']),
            'model' => fake()->bothify('Serie-###'),
            'year' => fake()->numberBetween(2005, 2024),
            'vehicle_type' => fake()->randomElement(['pickup', 'truck_small', 'truck_medium', 'truck_large']),
            'max_capacity_kg' => fake()->randomFloat(2, 100, 5000),
            // status omitido: default 'active' en la migracion.
        ];
    }

    /**
     * Ancla el Vehicle a un Operator concreto. Unica via soportada para crear un
     * Vehicle con esta factory (definition() no setea operator_id).
     */
    public function forOperator(Operator $operator): static
    {
        return $this->state(fn (array $attributes): array => [
            'operator_id' => $operator->id,
        ]);
    }
}
