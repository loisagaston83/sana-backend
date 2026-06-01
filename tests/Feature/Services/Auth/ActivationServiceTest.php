<?php

namespace Tests\Feature\Services\Auth;

use App\Exceptions\InvalidActivationTokenException;
use App\Models\User;
use App\Models\UserActivationToken;
use App\Notifications\ActivationNotification;
use App\Services\Auth\ActivationService;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ActivationService (T04-A2) — tokens de activación single-use, hasheados (SHA-256
 * en DB, plano solo en el mail), TTL 48h (REGLA-008), consume() atómico.
 *
 * Código de SEGURIDAD: los tests fijan que en DB NUNCA viaja el plano, que la
 * invalidación del token anterior es efectiva (incluso con 2 previos), que un
 * token usado/expirado/inexistente da el MISMO error (sin pistas), y que consume()
 * es todo-o-nada (rollback verificado).
 *
 * Driver de tests = SQLite :memory:.
 */
class ActivationServiceTest extends TestCase
{
    use RefreshDatabase;

    private function service(): ActivationService
    {
        return new ActivationService;
    }

    // ───────────────────────────── generate ─────────────────────────────

    #[Test]
    public function generate_crea_token_con_ttl_48h_y_sin_usar(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $token = $this->service()->generate($user);

        $this->assertTrue($token->expires_at->isFuture(), 'expires_at debe ser futuro');
        $this->assertEqualsWithDelta(
            now()->addHours(48)->timestamp,
            $token->expires_at->timestamp,
            120,
            'expires_at debe ser ~48h en el futuro'
        );
        $this->assertNull($token->used_at, 'el token nuevo no está usado');
    }

    #[Test]
    public function generate_guarda_el_hash_no_el_plano(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $token = $this->service()->generate($user);

        $plain = null;
        Notification::assertSentTo($user, ActivationNotification::class, function ($notification) use (&$plain) {
            $plain = $notification->plainToken;

            return true;
        });

        $this->assertNotNull($plain, 'la notification debe llevar el token plano');
        $this->assertSame(hash('sha256', $plain), $token->token, 'en DB se guarda el hash SHA-256 del plano');
        $this->assertNotSame($plain, $token->token, 'en DB NO se guarda el plano');
    }

    #[Test]
    public function generate_invalida_los_tokens_previos_no_usados(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        // Dos previos activos: AMBOS deben quedar invalidados.
        $prev1 = UserActivationToken::factory()->create(['user_id' => $user->id]);
        $prev2 = UserActivationToken::factory()->create(['user_id' => $user->id]);

        $nuevo = $this->service()->generate($user);

        $this->assertNotNull($prev1->fresh()->used_at, 'previo 1 debe quedar invalidado');
        $this->assertNotNull($prev2->fresh()->used_at, 'previo 2 debe quedar invalidado');
        $this->assertNull($nuevo->fresh()->used_at, 'el token nuevo queda activo');
    }

    #[Test]
    public function generate_encola_la_notificacion_con_el_plano_correcto(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $token = $this->service()->generate($user);

        Notification::assertSentTo($user, ActivationNotification::class, function (ActivationNotification $n) use ($token) {
            // El plano notificado debe corresponder al hash guardado en DB.
            return hash('sha256', $n->plainToken) === $token->token;
        });
    }

    // ───────────────────────────── validate ─────────────────────────────

    #[Test]
    public function validate_token_valido_retorna_el_modelo(): void
    {
        $user = User::factory()->create();
        $plain = Str::random(64);
        $token = UserActivationToken::factory()->create([
            'user_id' => $user->id,
            'token' => hash('sha256', $plain),
        ]);

        $result = $this->service()->validate($plain);

        $this->assertTrue($result->is($token), 'validate debe retornar el token correcto');
    }

    #[Test]
    public function validate_token_usado_lanza(): void
    {
        $user = User::factory()->create();
        $plain = Str::random(64);
        UserActivationToken::factory()->used()->create([
            'user_id' => $user->id,
            'token' => hash('sha256', $plain),
        ]);

        $this->expectException(InvalidActivationTokenException::class);
        $this->service()->validate($plain);
    }

    #[Test]
    public function validate_token_expirado_lanza(): void
    {
        $user = User::factory()->create();
        $plain = Str::random(64);
        UserActivationToken::factory()->expired()->create([
            'user_id' => $user->id,
            'token' => hash('sha256', $plain),
        ]);

        $this->expectException(InvalidActivationTokenException::class);
        $this->service()->validate($plain);
    }

    #[Test]
    public function validate_token_inexistente_lanza(): void
    {
        $this->expectException(InvalidActivationTokenException::class);
        $this->service()->validate(Str::random(64));
    }

    // ───────────────────────────── consume ─────────────────────────────

    #[Test]
    public function consume_happy_path_setea_password_estado_y_marca_token(): void
    {
        $user = User::factory()->create(); // status default pending_activation
        $plain = Str::random(64);
        $token = UserActivationToken::factory()->create([
            'user_id' => $user->id,
            'token' => hash('sha256', $plain),
        ]);

        $this->service()->consume($token, 'mi-nuevo-password');

        $fresh = $user->fresh();
        $this->assertTrue(Hash::check('mi-nuevo-password', $fresh->password), 'password seteado y hasheado');
        $this->assertSame('active', $fresh->status, 'status pasa a active');
        $this->assertNotNull($fresh->activated_at, 'activated_at seteado');
        $this->assertNotNull($token->fresh()->used_at, 'el token queda marcado como usado');
    }

    #[Test]
    public function consume_es_atomico_revierte_todo_si_falla(): void
    {
        $user = User::factory()->create(); // pending_activation
        $passwordOriginal = $user->password;

        // Token persistido válido (su hash ocupa la columna unique).
        $existente = UserActivationToken::factory()->create(['user_id' => $user->id]);

        // Token NUEVO (sin id) con el MISMO hash → su INSERT viola el unique de
        // `token` DESPUÉS de que consume ya tocó al user → fuerza rollback.
        $colisionante = new UserActivationToken([
            'user_id' => $user->id,
            'token' => $existente->token,
            'expires_at' => now()->addHours(48),
        ]);

        // Capturamos SOLO la QueryException del unique violation. Un Throwable
        // distinto (p.ej. clase del service inexistente en RED) NO debe atraparse
        // acá: propaga y el test falla — evita el falso verde.
        try {
            $this->service()->consume($colisionante, 'password-que-no-debe-quedar');
            $this->fail('consume debió lanzar por la violación de unique');
        } catch (QueryException $e) {
            // esperado — la transacción debe revertir TODO
        }

        $fresh = $user->fresh();
        $this->assertSame('pending_activation', $fresh->status, 'rollback: status sin cambiar');
        $this->assertSame($passwordOriginal, $fresh->password, 'rollback: password sin cambiar');
        $this->assertNull($fresh->activated_at, 'rollback: activated_at sigue null');
        $this->assertDatabaseCount('user_activation_tokens', 1); // el colisionante NO se insertó
    }

    // ───────────────────────────── resend ─────────────────────────────

    #[Test]
    public function resend_genera_y_notifica_si_pending_activation(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->status = 'pending_activation';
        $user->save();

        $this->service()->resend($user->email);

        Notification::assertSentTo($user, ActivationNotification::class);
        $this->assertSame(1, $user->activationTokens()->whereNull('used_at')->count(), 'debe quedar un token activo nuevo');
    }

    #[Test]
    public function resend_no_genera_si_active(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->status = 'active';
        $user->save();

        $this->service()->resend($user->email);

        Notification::assertNothingSent();
        $this->assertSame(0, $user->activationTokens()->count(), 'cuenta activa no recibe token');
    }

    #[Test]
    public function resend_no_genera_si_suspended(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->status = 'suspended';
        $user->save();

        $this->service()->resend($user->email);

        Notification::assertNothingSent();
    }

    #[Test]
    public function resend_no_genera_si_email_inexistente(): void
    {
        Notification::fake();

        // Anti-enumeración: email inexistente → mismo observable, sin excepción.
        $this->service()->resend('nadie-resend@example.test');

        Notification::assertNothingSent();
    }

    #[Test]
    public function resend_es_silencioso_void_siempre(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->status = 'active';
        $user->save();

        // Contrato: void SIEMPRE, también para estados que no generan token.
        $this->assertNull($this->service()->resend($user->email));
    }

    #[Test]
    public function resend_rate_limit_bloquea_el_cuarto(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $user->status = 'pending_activation';
        $user->save();

        for ($i = 0; $i < 4; $i++) {
            $this->service()->resend($user->email);
        }

        // 3/hora por email: el 4º cae silencioso (espeja sendResetLink, R4).
        Notification::assertSentToTimes($user, ActivationNotification::class, 3);
    }
}
