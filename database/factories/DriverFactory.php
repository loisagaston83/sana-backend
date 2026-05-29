<?php

namespace Database\Factories;

use App\Models\Driver;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Driver>
 *
 * `uuid` se omite (auto-gen vía HasUuid). `status` se omite (default 'active' en
 * la migración). user_id y operator_id se crean inline y de forma consistente
 * (el user pertenece al operador, como exige el dominio); si se usa con un
 * Operator bindeado distinto, BelongsToOperator tirará
 * CrossTenantAssignmentException (override operator_id en ese caso).
 */
class DriverFactory extends Factory
{
    protected $model = Driver::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $operator = Operator::create([
            'business_name' => fake()->company(),
            'cuit' => '30-'.fake()->unique()->numerify('########').'-0',
        ]);

        $user = User::factory()->create();
        $operator->allUsers()->attach($user->id, ['status' => 'active', 'joined_at' => now()]);

        return [
            'operator_id' => $operator->id,
            'user_id' => $user->id,
            'first_name' => fake()->firstName(),
            'last_name' => fake()->lastName(),
            'dni' => (string) fake()->numberBetween(20000000, 45000000),
            'phone' => fake()->phoneNumber(),
            'license_number' => 'LIC-'.fake()->unique()->numerify('######'),
            'license_class' => fake()->randomElement(['B1', 'C', 'D2']),
            'license_expires_at' => fake()->dateTimeBetween('+1 year', '+5 years')->format('Y-m-d'),
            'preferred_zone' => fake()->optional()->city(),
            'weekly_days_off' => fake()->randomElements(
                ['monday', 'tuesday', 'wednesday', 'thursday', 'friday', 'saturday', 'sunday'],
                2
            ),
        ];
    }

    /** Estado: chofer de licencia (status = on_leave). */
    public function onLeave(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => 'on_leave',
        ]);
    }
}
