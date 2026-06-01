<?php

namespace Tests\Feature\Http\Controllers\Api\Auth;

use App\Models\User;
use App\Notifications\ActivationNotification;
use App\Notifications\PasswordResetNotification;
use App\Services\Auth\ActivationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * AuthController (E3b) — endpoints PÚBLICOS sin sesión: forgot-password,
 * reset-password, activate. Primer cableado end-to-end real: ruta con name() →
 * FormRequest (T04-D) → controller skinny → service (T04-A) → Handler (E2)
 * traduce los fallos al envelope. resend (E3c), login (E3d) y logout/change (E4)
 * NO se cubren acá.
 */
class AuthControllerTest extends TestCase
{
    use RefreshDatabase;

    // ───────────────────────────── forgot-password ─────────────────────────────

    #[Test]
    public function forgot_password_email_inexistente_devuelve_200_silencioso(): void
    {
        Notification::fake();

        $this->postJson('/api/v1/forgot-password', ['email' => 'nadie@example.test'])
            ->assertStatus(200)
            ->assertExactJson(['message' => 'Si el email existe en el sistema, recibirás un link de recuperación en breve.']);

        // Silencioso: email inexistente → mismo 200, sin notificar a nadie.
        Notification::assertNothingSent();
    }

    #[Test]
    public function forgot_password_email_existente_mismo_200_y_envia(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $this->postJson('/api/v1/forgot-password', ['email' => $user->email])
            ->assertStatus(200)
            ->assertExactJson(['message' => 'Si el email existe en el sistema, recibirás un link de recuperación en breve.']);

        Notification::assertSentTo($user, PasswordResetNotification::class);
    }

    // ───────────────────────────── reset-password ─────────────────────────────

    #[Test]
    public function reset_password_token_valido_devuelve_200_y_cambia_pass(): void
    {
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $this->postJson('/api/v1/reset-password', [
            'token' => $token,
            'email' => $user->email,
            'password' => 'nueva-password123',
            'password_confirmation' => 'nueva-password123',
        ])
            ->assertStatus(200)
            ->assertExactJson(['message' => 'Contraseña restablecida correctamente. Iniciá sesión con tu nueva contraseña.']);

        $this->assertTrue(Hash::check('nueva-password123', $user->fresh()->password));
    }

    #[Test]
    public function reset_password_token_invalido_devuelve_422_invalid_reset_token(): void
    {
        $user = User::factory()->create();

        $this->postJson('/api/v1/reset-password', [
            'token' => 'token-totalmente-invalido',
            'email' => $user->email,
            'password' => 'nueva-password123',
            'password_confirmation' => 'nueva-password123',
        ])
            ->assertStatus(422)
            ->assertJsonFragment(['code' => 'invalid_reset_token']);
    }

    // ───────────────────────────── activate ─────────────────────────────

    #[Test]
    public function activate_token_valido_devuelve_200_y_activa_cuenta(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->status = 'pending_activation';
        $user->save();

        // Emite un token real y captura el PLANO desde la notification (mismo
        // patrón que ActivationServiceTest: en DB vive el hash, el plano solo viaja).
        app(ActivationService::class)->generate($user);
        $plain = null;
        Notification::assertSentTo($user, ActivationNotification::class, function ($n) use (&$plain) {
            $plain = $n->plainToken;

            return true;
        });

        $this->postJson('/api/v1/activate', [
            'token' => $plain,
            'password' => 'activada-password123',
            'password_confirmation' => 'activada-password123',
        ])
            ->assertStatus(200)
            ->assertExactJson(['message' => 'Cuenta activada correctamente. Ya podés iniciar sesión.']);

        $this->assertSame('active', $user->fresh()->status);
    }

    #[Test]
    public function activate_token_invalido_devuelve_422_invalid_activation_token(): void
    {
        $this->postJson('/api/v1/activate', [
            'token' => 'token-totalmente-invalido',
            'password' => 'activada-password123',
            'password_confirmation' => 'activada-password123',
        ])
            ->assertStatus(422)
            ->assertJsonFragment(['code' => 'invalid_activation_token']);
    }

    // ───────────────────────────── activate/resend ─────────────────────────────

    #[Test]
    public function resend_pending_devuelve_200_y_notifica(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->status = 'pending_activation';
        $user->save();

        $this->postJson('/api/v1/activate/resend', ['email' => $user->email])
            ->assertStatus(200)
            ->assertExactJson(['message' => 'Si tu cuenta existe y aún no fue activada, recibirás un nuevo link de activación.']);

        Notification::assertSentTo($user, ActivationNotification::class);
    }

    #[Test]
    public function resend_inexistente_mismo_200_silencioso(): void
    {
        Notification::fake();

        // Corazón del anti-enumeración: email inexistente → MISMO 200, MISMO body.
        $this->postJson('/api/v1/activate/resend', ['email' => 'nadie-resend@example.test'])
            ->assertStatus(200)
            ->assertExactJson(['message' => 'Si tu cuenta existe y aún no fue activada, recibirás un nuevo link de activación.']);

        Notification::assertNothingSent();
    }

    #[Test]
    public function resend_active_mismo_200_silencioso(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->status = 'active';
        $user->save();

        $this->postJson('/api/v1/activate/resend', ['email' => $user->email])
            ->assertStatus(200)
            ->assertExactJson(['message' => 'Si tu cuenta existe y aún no fue activada, recibirás un nuevo link de activación.']);

        Notification::assertNothingSent();
    }

    // ───────────────────────────── login ─────────────────────────────

    /**
     * Monta un operador + membresía activa para el user (espeja ResolveOperatorTest).
     */
    private function addActiveMembership(int $userId): void
    {
        $operatorId = (int) DB::table('operators')->insertGetId([
            'uuid' => 'bbbbbbbb-0000-0000-0000-000000000001',
            'business_name' => 'Operador Login Test',
            'cuit' => '30-71234567-4',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('operator_user')->insert([
            'operator_id' => $operatorId,
            'user_id' => $userId,
            'joined_at' => now(),
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    #[Test]
    public function login_valido_devuelve_200_y_data(): void
    {
        $user = User::factory()->create(); // password = 'password'
        $user->status = 'active';
        $user->save();
        $this->addActiveMembership($user->id);

        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(200)
            ->assertJsonPath('data.uuid', $user->uuid)
            ->assertJsonPath('data.name', $user->name)
            ->assertJsonPath('data.email', $user->email)
            ->assertJsonPath('data.status', 'active')
            ->assertJsonPath('data.operators_count', 1); // count REAL de membresías activas

        // E4-2: login exitoso deja la sesión establecida (en el request).
        $this->assertAuthenticated();
    }

    #[Test]
    public function login_credenciales_invalidas_401(): void
    {
        $user = User::factory()->create();
        $user->status = 'active';
        $user->save();

        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password-incorrecta'])
            ->assertStatus(401)
            ->assertJsonFragment(['code' => 'invalid_credentials']);

        // Guard de seguridad: el camino de error NO establece sesión.
        $this->assertGuest();
    }

    #[Test]
    public function login_no_activada_401(): void
    {
        $user = User::factory()->create();
        $user->status = 'pending_activation';
        $user->save();

        // Password CORRECTA: solo el dueño llega al mensaje específico.
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(401)
            ->assertJsonFragment(['code' => 'account_not_activated']);
    }

    #[Test]
    public function login_bloqueada_401_con_locked_until_iso8601(): void
    {
        $user = User::factory()->create();
        $user->status = 'active';
        $user->failed_login_attempts = 5;
        $user->locked_until = now()->addMinutes(15);
        $user->save();

        // Cierra el lazo E1a (cast) + E1b (transporte) + E2b (render) + E0a (shape) por HTTP.
        $response = $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(401)
            ->assertJsonFragment(['code' => 'account_locked']);

        $lockedUntil = $response->json('errors.locked_until');
        $this->assertNotNull($lockedUntil, 'errors.locked_until debe estar presente');
        $this->assertMatchesRegularExpression(
            '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}[+-]\d{2}:\d{2}$/',
            $lockedUntil,
            'locked_until debe ser ISO8601 con offset'
        );
    }

    #[Test]
    public function login_suspendida_401_generico(): void
    {
        $user = User::factory()->create();
        $user->status = 'suspended';
        $user->save();

        // REGLA-005: suspendida es INDISTINGUIBLE de credencial inválida (no filtra estado).
        $this->postJson('/api/v1/login', ['email' => $user->email, 'password' => 'password'])
            ->assertStatus(401)
            ->assertJsonFragment(['code' => 'invalid_credentials']);
    }

    // ───────────────────────────── logout ─────────────────────────────

    /**
     * Solo se cubre la PROTECCIÓN de la ruta (sin auth → 401).
     *
     * El happy-path de logout (200 + invalidación de sesión) requiere que corra
     * StartSession, que en la suite solo se activa vía fromFrontend de Sanctum
     * (Origin/Referer matcheando dominio stateful) — no reproducible de forma
     * confiable con SESSION_DRIVER=array sin deformar el pipeline de producción.
     * La mecánica de invalidación está cubierta en AuthServiceTest::logout_*; la
     * integración cookie-stateful real se verifica manualmente (handoff T08).
     */
    #[Test]
    public function logout_sin_auth_devuelve_401(): void
    {
        // auth:sanctum rechaza antes de tocar session() → 401 limpio.
        $this->postJson('/api/v1/logout')
            ->assertStatus(401);
    }
}
