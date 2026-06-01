<?php

namespace Tests\Feature\Http\Controllers\Api\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * AccountController (E4-4) — bounded context Account (account.md). Endpoint
 * PATCH /me/password (cambio de password autenticado).
 *
 * Por HTTP se cubre la PROTECCIÓN de ruta (sin auth → 401) y los dos caminos de
 * ERROR (wrong_current_password / same_password), que el service lanza ANTES de
 * tocar session()->getId() → no requieren StartSession.
 *
 * El happy-path (200 + invalidación de las OTRAS sesiones) NO se testea por HTTP:
 * depende de StartSession, que en la suite solo corre vía fromFrontend de Sanctum
 * (no reproducible con SESSION_DRIVER=array sin deformar producción — ver E4-3).
 * Está cubierto en PasswordServiceTest::change_invalida_otras_sesiones_mantiene_la_actual;
 * la integración cookie-stateful real se verifica manualmente (handoff T08).
 */
class AccountControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function change_password_sin_auth_devuelve_401(): void
    {
        // auth:sanctum rechaza antes de tocar el service → 401 limpio.
        $this->patchJson('/api/v1/me/password', [
            'current_password' => 'password',
            'password' => 'nueva-password123',
            'password_confirmation' => 'nueva-password123',
        ])->assertStatus(401);
    }

    #[Test]
    public function change_password_current_incorrecto_devuelve_422(): void
    {
        $user = User::factory()->create(); // password = 'password'

        $this->actingAs($user, 'sanctum')
            ->patchJson('/api/v1/me/password', [
                'current_password' => 'password-equivocada',
                'password' => 'nueva-password123',
                'password_confirmation' => 'nueva-password123',
            ])
            ->assertStatus(422)
            ->assertJsonFragment(['code' => 'wrong_current_password']);
    }

    #[Test]
    public function change_password_nuevo_igual_al_actual_devuelve_422(): void
    {
        $user = User::factory()->create(); // password = 'password'

        // current correcto, nuevo === actual → REGLA-012 (el throw va antes de session()).
        $this->actingAs($user, 'sanctum')
            ->patchJson('/api/v1/me/password', [
                'current_password' => 'password',
                'password' => 'password',
                'password_confirmation' => 'password',
            ])
            ->assertStatus(422)
            ->assertJsonFragment(['code' => 'same_password']);
    }
}
