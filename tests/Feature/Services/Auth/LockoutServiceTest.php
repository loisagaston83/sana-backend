<?php

namespace Tests\Feature\Services\Auth;

use App\Models\User;
use App\Notifications\AccountLockedNotification;
use App\Services\Auth\LockoutService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * LockoutService (T04-A1) — bloqueo de cuenta tras MAX_ATTEMPTS=5 intentos
 * fallidos, durante LOCK_MINUTES=15. Código de SEGURIDAD: los tests fijan el
 * umbral EXACTO (el 5º intento bloquea, el 4º no) para que un off-by-one no pase.
 *
 * `failed_login_attempts` y `locked_until` NO son fillable → se setean por
 * asignación directa + save() en el setup (no por mass-assignment del factory).
 * Asserts de tiempo robustos: se afirma isFuture()/isPast(), nunca igualdad al
 * segundo. Driver de tests = SQLite :memory:.
 */
class LockoutServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): LockoutService
    {
        return new LockoutService;
    }

    private function userWithAttempts(int $attempts): User
    {
        $user = User::factory()->create();
        $user->failed_login_attempts = $attempts;
        $user->save();

        return $user;
    }

    #[Test]
    public function increment_suma_uno_y_persiste(): void
    {
        $user = User::factory()->create(); // default 0

        $this->service()->increment($user);

        $this->assertEquals(1, $user->fresh()->failed_login_attempts, 'increment debe sumar 1 y persistir');
    }

    #[Test]
    public function quinto_intento_dispara_el_bloqueo(): void
    {
        $user = $this->userWithAttempts(4);

        $this->service()->increment($user); // 4 -> 5

        $fresh = $user->fresh();
        $this->assertEquals(5, $fresh->failed_login_attempts);
        $this->assertNotNull($fresh->locked_until, 'al 5º intento (4→5) debe quedar bloqueado');
        $this->assertTrue(Carbon::parse($fresh->locked_until)->isFuture(), 'locked_until debe ser futuro');
    }

    #[Test]
    public function cuarto_intento_no_bloquea(): void
    {
        $user = $this->userWithAttempts(3);

        $this->service()->increment($user); // 3 -> 4

        $fresh = $user->fresh();
        $this->assertEquals(4, $fresh->failed_login_attempts);
        $this->assertNull($fresh->locked_until, 'antes del umbral (3→4) NO debe bloquear');
    }

    #[Test]
    public function encola_la_notificacion_al_cruzar_el_umbral(): void
    {
        Notification::fake();
        $user = $this->userWithAttempts(4);

        $this->service()->increment($user); // -> 5

        Notification::assertSentTo(
            $user,
            AccountLockedNotification::class,
            function (AccountLockedNotification $notification) use ($user) {
                // La instancia debe llevar el locked_until que increment() seteó.
                // Comparación a granularidad de minuto: el Carbon en memoria trae
                // microsegundos y el valor persistido no, por lo que igualdad
                // exacta sería frágil.
                $persisted = Carbon::parse($user->fresh()->locked_until);

                return $notification->lockedUntil->isFuture()
                    && $notification->lockedUntil->format('Y-m-d H:i') === $persisted->format('Y-m-d H:i');
            }
        );
    }

    #[Test]
    public function no_encola_notificacion_antes_del_umbral(): void
    {
        Notification::fake();
        $user = $this->userWithAttempts(3);

        $this->service()->increment($user); // -> 4

        Notification::assertNothingSent();
    }

    #[Test]
    public function no_renotifica_si_ya_estaba_en_el_umbral(): void
    {
        Notification::fake();

        // Ya bloqueado (5 intentos + locked_until futuro). Si increment se llamara
        // de nuevo (5→6), NO debe re-notificar: solo el cruce exacto notifica.
        $user = $this->userWithAttempts(5);
        $user->locked_until = now()->addMinutes(15);
        $user->save();

        $this->service()->increment($user); // 5 -> 6

        Notification::assertNothingSent();
    }

    #[Test]
    public function is_locked_true_con_locked_until_futuro(): void
    {
        $user = User::factory()->create();
        $user->locked_until = now()->addMinutes(15);
        $user->save();

        $this->assertTrue($this->service()->isLocked($user->fresh()), 'locked_until futuro → bloqueado');
    }

    #[Test]
    public function is_locked_false_con_locked_until_null(): void
    {
        $user = User::factory()->create(); // locked_until null

        $this->assertFalse($this->service()->isLocked($user->fresh()), 'locked_until null → no bloqueado');
    }

    #[Test]
    public function is_locked_false_con_locked_until_pasado(): void
    {
        $user = User::factory()->create();
        $user->locked_until = now()->subMinute();
        $user->save();

        $this->assertFalse($this->service()->isLocked($user->fresh()), 'locked_until pasado → no bloqueado (bloqueo expirado)');
    }

    #[Test]
    public function reset_limpia_contador_y_bloqueo(): void
    {
        $user = $this->userWithAttempts(5);
        $user->locked_until = now()->addMinutes(15);
        $user->save();

        $this->service()->reset($user);

        $fresh = $user->fresh();
        $this->assertEquals(0, $fresh->failed_login_attempts, 'reset debe poner failed_login_attempts en 0');
        $this->assertNull($fresh->locked_until, 'reset debe limpiar locked_until');
    }
}
