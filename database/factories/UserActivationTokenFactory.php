<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\UserActivationToken;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<UserActivationToken>
 *
 * Token base = válido: `expires_at` futuro (48 h, REGLA-008) y `used_at` null.
 * `user_id` se crea inline vía User::factory() salvo override. States: expired()
 * (vencido) y used() (consumido).
 */
class UserActivationTokenFactory extends Factory
{
    protected $model = UserActivationToken::class;

    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'token' => hash('sha256', Str::random(40)),
            'expires_at' => now()->addHours(48),
            'used_at' => null,
        ];
    }

    /** Estado: token vencido (expires_at en el pasado). */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'expires_at' => now()->subHour(),
        ]);
    }

    /** Estado: token ya consumido (used_at seteado). */
    public function used(): static
    {
        return $this->state(fn (array $attributes) => [
            'used_at' => now(),
        ]);
    }
}
