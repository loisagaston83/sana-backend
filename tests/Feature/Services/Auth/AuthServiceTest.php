<?php

namespace Tests\Feature\Services\Auth;

use App\Exceptions\AccountLockedException;
use App\Exceptions\AccountNotActivatedException;
use App\Exceptions\InvalidCredentialsException;
use App\Models\User;
use App\Services\Auth\AuthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use OwenIt\Auditing\Models\Audit;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * AuthService (T04-A4) — orquesta el login (password-ANTES-de-estado) y el logout.
 *
 * Decisión de seguridad CLAVE (REGLA-005): el estado de la cuenta se evalúa SOLO
 * después de validar la password. Un atacante con password incorrecta recibe
 * SIEMPRE InvalidCredentialsException, sea la cuenta inexistente, suspendida o
 * pending — nunca se filtra existencia/estado. Solo el dueño real (password
 * correcta) puede ver el mensaje distinto de "cuenta no activada".
 *
 * Driver de tests = SQLite :memory:. Password por default del UserFactory = 'password'.
 */
class AuthServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): AuthService
    {
        return app(AuthService::class);
    }

    private function authEventCount(string $event): int
    {
        return Audit::query()
            ->where('auditable_type', 'auth-event')
            ->where('event', $event)
            ->count();
    }

    private function userWithStatus(string $status): User
    {
        $user = User::factory()->create(); // password = 'password'
        $user->status = $status;
        $user->save();

        return $user;
    }

    // ───────────────────────────── happy path ─────────────────────────────

    #[Test]
    public function login_exitoso_resetea_lockout_setea_last_login_y_audita(): void
    {
        $service = $this->service();
        $user = $this->userWithStatus('active');
        $user->failed_login_attempts = 3; // debe resetearse a 0
        $user->save();

        $result = $service->attempt($user->email, 'password', request());

        $this->assertTrue($result->is($user));
        $fresh = $user->fresh();
        $this->assertSame(0, $fresh->failed_login_attempts, 'login exitoso resetea el contador');
        $this->assertNotNull($fresh->last_login_at, 'login exitoso setea last_login_at');
        $this->assertSame(1, $this->authEventCount('login'), 'audita login');
    }

    #[Test]
    public function login_exitoso_establece_la_sesion(): void
    {
        $service = $this->service();
        $user = $this->userWithStatus('active');

        $service->attempt($user->email, 'password', request());

        // E4-2: attempt() establece la sesión vía Auth::login. Sin round-trip
        // cross-request (SESSION_DRIVER=array): se verifica dentro del mismo request.
        $this->assertAuthenticatedAs($user);
    }

    // ───────────────────────────── credenciales ─────────────────────────────

    #[Test]
    public function usuario_inexistente_lanza_invalid_credentials_sin_login(): void
    {
        $service = $this->service();

        try {
            $service->attempt('nadie@sana.local', 'cualquier', request());
            $this->fail('debió lanzar InvalidCredentialsException');
        } catch (InvalidCredentialsException $e) {
            // esperado
        }

        $this->assertSame(0, $this->authEventCount('login'), 'no audita login para inexistente');
    }

    #[Test]
    public function password_incorrecta_incrementa_lockout_y_audita_login_failed(): void
    {
        $service = $this->service();
        $user = $this->userWithStatus('active');

        try {
            $service->attempt($user->email, 'password-incorrecta', request());
            $this->fail('debió lanzar InvalidCredentialsException');
        } catch (InvalidCredentialsException $e) {
            // esperado
        }

        $this->assertSame(1, $user->fresh()->failed_login_attempts, 'password incorrecta incrementa lockout');
        $this->assertSame(1, $this->authEventCount('login_failed'), 'audita login_failed');

        // attempted_email queda en el context (new_values).
        $audit = Audit::query()->where('auditable_type', 'auth-event')->where('event', 'login_failed')->latest('id')->first();
        $this->assertSame($user->email, $audit->new_values['attempted_email'] ?? null);
    }

    // ───────────────────── orden de seguridad (REGLA-005) ─────────────────────

    #[Test]
    public function suspended_con_password_correcta_es_indistinguible_de_credencial_invalida(): void
    {
        $service = $this->service();
        $user = $this->userWithStatus('suspended');

        $caught = null;
        try {
            $service->attempt($user->email, 'password', request()); // password CORRECTA
            $this->fail('debió lanzar InvalidCredentialsException');
        } catch (InvalidCredentialsException $e) {
            $caught = $e;
        }

        // MISMO tipo Y MISMO mensaje que credencial incorrecta (no revela el estado).
        $this->assertInstanceOf(InvalidCredentialsException::class, $caught);
        $this->assertSame(
            InvalidCredentialsException::make()->getMessage(),
            $caught->getMessage(),
            'suspended con password correcta debe ser indistinguible de credencial inválida'
        );
        $this->assertSame(0, $this->authEventCount('login'), 'no audita login');
    }

    #[Test]
    public function suspended_con_password_incorrecta_lanza_invalid_credentials(): void
    {
        $service = $this->service();
        $user = $this->userWithStatus('suspended');

        $this->expectException(InvalidCredentialsException::class);
        $service->attempt($user->email, 'password-incorrecta', request());
    }

    #[Test]
    public function pending_con_password_correcta_lanza_account_not_activated(): void
    {
        $service = $this->service();
        $user = $this->userWithStatus('pending_activation');

        // Solo el dueño con la password correcta llega a este mensaje distinto.
        $this->expectException(AccountNotActivatedException::class);
        $service->attempt($user->email, 'password', request());
    }

    #[Test]
    public function pending_con_password_incorrecta_lanza_invalid_credentials_no_revela_estado(): void
    {
        // Test que PRUEBA el orden password-primero: con password incorrecta NO se
        // revela el estado pending (sería AccountNotActivated si el orden estuviera invertido).
        $service = $this->service();
        $user = $this->userWithStatus('pending_activation');

        $this->expectException(InvalidCredentialsException::class);
        $service->attempt($user->email, 'password-incorrecta', request());
    }

    // ───────────────────────────── lockout ─────────────────────────────

    #[Test]
    public function cuenta_bloqueada_lanza_account_locked_sin_validar_password(): void
    {
        $service = $this->service();
        $user = $this->userWithStatus('active');
        $user->failed_login_attempts = 5;
        $user->locked_until = now()->addMinutes(15);
        $user->save();

        $caught = null;
        try {
            // password CORRECTA, pero bloqueado → ni siquiera se valida.
            $service->attempt($user->email, 'password', request());
            $this->fail('debió lanzar AccountLockedException');
        } catch (AccountLockedException $e) {
            $caught = $e;
        }

        // La excepción transporta el locked_until del user (para errors.locked_until en E2).
        // Comparo contra el valor persistido (fresh): ambos vienen de DB a precisión de
        // segundo, evitando un mismatch sub-segundo contra el Carbon en memoria.
        $this->assertNotNull($caught);
        $this->assertTrue(
            $user->fresh()->locked_until->equalTo($caught->lockedUntil()),
            'la excepción debe transportar el locked_until del user bloqueado'
        );

        // No se incrementa de nuevo (sigue en 5) ni se audita login.
        $this->assertSame(5, $user->fresh()->failed_login_attempts, 'bloqueado no incrementa de nuevo');
        $this->assertSame(0, $this->authEventCount('login'), 'bloqueado no audita login');
    }

    // ───────────────────────────── logout ─────────────────────────────

    #[Test]
    public function logout_invalida_la_sesion_y_audita(): void
    {
        $service = $this->service();
        $user = User::factory()->create();

        $session = $this->app['session']->driver();
        $session->start();
        $request = Request::create('/logout', 'POST');
        $request->setLaravelSession($session);
        $request->setUserResolver(fn () => $user);

        $oldId = $session->getId();
        $service->logout($request);

        $this->assertNotSame($oldId, $session->getId(), 'logout invalida (regenera) la sesión actual');
        $this->assertSame(1, $this->authEventCount('logout'), 'audita logout');
    }
}
