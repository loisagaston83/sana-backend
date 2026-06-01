<?php

namespace Tests\Feature\Services\Auth;

use App\Exceptions\IncorrectCurrentPasswordException;
use App\Exceptions\InvalidPasswordResetException;
use App\Exceptions\NewPasswordSameAsCurrentException;
use App\Models\User;
use App\Notifications\PasswordResetNotification;
use App\Services\Auth\PasswordService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use OwenIt\Auditing\Models\Audit;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PasswordService (T04-A3) — envío silencioso de reset link (rate-limited),
 * reset e invalidación REAL de sesiones (driver database, ADR-0021), cambio de
 * password con REGLA-009/012.
 *
 * Código de SEGURIDAD:
 *  - sendResetLink es SILENCIOSO: mismo observable exista o no el email y se
 *    exceda o no el rate limit (no revela existencia).
 *  - Invalidación de sesiones se asevera sobre filas REALES de `sessions`
 *    (REGLA-010 todas; REGLA-009 todas menos la actual).
 *  - Un fallo (token inválido / current incorrecto / new==current) NO deja
 *    rastro de éxito: password sin cambiar, delta de audit = 0, sesiones intactas.
 *
 * Driver de tests = SQLite :memory:. El password por default del UserFactory es
 * 'password' (Hash::make('password')).
 */
class PasswordServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): PasswordService
    {
        return app(PasswordService::class);
    }

    private function seedSession(string $id, int $userId): void
    {
        DB::table('sessions')->insert([
            'id' => $id,
            'user_id' => $userId,
            'ip_address' => '127.0.0.1',
            'user_agent' => 'phpunit',
            'payload' => 'x',
            'last_activity' => now()->getTimestamp(),
        ]);
    }

    private function authEventCount(string $event): int
    {
        return Audit::query()
            ->where('auditable_type', 'auth-event')
            ->where('event', $event)
            ->count();
    }

    // ───────────────────────── sendResetLink ─────────────────────────

    #[Test]
    public function send_reset_link_email_existente_envia(): void
    {
        config(['auth.passwords.users.throttle' => 0]); // aislar del throttle del broker
        Notification::fake();
        $service = $this->service();
        $user = User::factory()->create();

        $service->sendResetLink($user->email);

        Notification::assertSentTo($user, PasswordResetNotification::class);
    }

    #[Test]
    public function send_reset_link_email_inexistente_no_envia_mismo_observable(): void
    {
        Notification::fake();
        $service = $this->service();

        // Observable idéntico al happy path: void, sin excepción.
        $service->sendResetLink('nadie@sana.local');

        Notification::assertNothingSent();
        $this->assertDatabaseCount('password_reset_tokens', 0);
    }

    #[Test]
    public function send_reset_link_rate_limit_bloquea_el_cuarto(): void
    {
        config(['auth.passwords.users.throttle' => 0]); // sin throttle del broker → mide SOLO nuestro limiter
        Notification::fake();
        $service = $this->service();
        $user = User::factory()->create();

        for ($i = 0; $i < 4; $i++) {
            $service->sendResetLink($user->email);
        }

        // 3/hora: el 4º no envía (mismo observable silencioso).
        Notification::assertSentToTimes($user, PasswordResetNotification::class, 3);
    }

    // ───────────────────────────── reset ─────────────────────────────

    #[Test]
    public function reset_token_valido_cambia_password_y_audita(): void
    {
        $service = $this->service();
        $user = User::factory()->create();
        $token = Password::createToken($user);

        $service->reset([
            'email' => $user->email,
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
            'token' => $token,
        ]);

        $this->assertTrue(Hash::check('brand-new-password', $user->fresh()->password));
        $this->assertSame(1, $this->authEventCount('password_reset'), 'debe auditar password_reset');
    }

    #[Test]
    public function reset_invalida_todas_las_sesiones(): void
    {
        $service = $this->service();
        $user = User::factory()->create();
        $this->seedSession('reset-s1', $user->id);
        $this->seedSession('reset-s2', $user->id);
        $this->seedSession('reset-s3', $user->id);
        $token = Password::createToken($user);

        $service->reset([
            'email' => $user->email,
            'password' => 'brand-new-password',
            'password_confirmation' => 'brand-new-password',
            'token' => $token,
        ]);

        $this->assertSame(
            0,
            DB::table('sessions')->where('user_id', $user->id)->count(),
            'REGLA-010: todas las sesiones del user deben borrarse'
        );
    }

    #[Test]
    public function reset_token_invalido_lanza_sin_efectos(): void
    {
        $service = $this->service();
        $user = User::factory()->create();
        $original = $user->password;
        $this->seedSession('reset-keep', $user->id);

        try {
            $service->reset([
                'email' => $user->email,
                'password' => 'brand-new-password',
                'password_confirmation' => 'brand-new-password',
                'token' => 'token-totalmente-invalido',
            ]);
            $this->fail('debió lanzar InvalidPasswordResetException');
        } catch (InvalidPasswordResetException $e) {
            // esperado
        }

        $this->assertSame($original, $user->fresh()->password, 'password sin cambiar');
        $this->assertSame(0, $this->authEventCount('password_reset'), 'un reset fallido NO audita');
        $this->assertSame(1, DB::table('sessions')->where('user_id', $user->id)->count(), 'sesiones intactas');
    }

    // ───────────────────────────── change ─────────────────────────────

    #[Test]
    public function change_current_ok_y_new_distinto_cambia_y_audita(): void
    {
        $service = $this->service();
        $user = User::factory()->create();

        $service->change($user, 'password', 'new-strong-password');

        $this->assertTrue(Hash::check('new-strong-password', $user->fresh()->password));
        $this->assertSame(1, $this->authEventCount('password_changed'), 'debe auditar password_changed');
    }

    #[Test]
    public function change_invalida_otras_sesiones_mantiene_la_actual(): void
    {
        $service = $this->service();
        $user = User::factory()->create();

        $currentId = session()->getId();
        $this->seedSession($currentId, $user->id);
        $this->seedSession('change-other-1', $user->id);
        $this->seedSession('change-other-2', $user->id);

        $service->change($user, 'password', 'new-strong-password');

        // REGLA-009: la sesión actual sobrevive; las otras se borran.
        $this->assertDatabaseHas('sessions', ['id' => $currentId]);
        $this->assertDatabaseMissing('sessions', ['id' => 'change-other-1']);
        $this->assertDatabaseMissing('sessions', ['id' => 'change-other-2']);
    }

    #[Test]
    public function change_current_incorrecto_lanza_sin_efectos(): void
    {
        $service = $this->service();
        $user = User::factory()->create();
        $original = $user->password;

        try {
            $service->change($user, 'current-incorrecto', 'new-strong-password');
            $this->fail('debió lanzar IncorrectCurrentPasswordException');
        } catch (IncorrectCurrentPasswordException $e) {
            // esperado
        }

        $this->assertSame($original, $user->fresh()->password, 'password sin cambiar');
        $this->assertSame(0, $this->authEventCount('password_changed'), 'NO audita');
    }

    #[Test]
    public function change_new_igual_al_current_lanza_regla_012(): void
    {
        $service = $this->service();
        $user = User::factory()->create();
        $original = $user->password;

        try {
            $service->change($user, 'password', 'password'); // new === current
            $this->fail('debió lanzar NewPasswordSameAsCurrentException');
        } catch (NewPasswordSameAsCurrentException $e) {
            // esperado
        }

        $this->assertSame($original, $user->fresh()->password, 'password sin cambiar');
        $this->assertSame(0, $this->authEventCount('password_changed'), 'NO audita');
    }
}
