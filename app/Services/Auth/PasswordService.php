<?php

namespace App\Services\Auth;

use App\Exceptions\IncorrectCurrentPasswordException;
use App\Exceptions\InvalidPasswordResetException;
use App\Exceptions\NewPasswordSameAsCurrentException;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;

/**
 * PasswordService (T04-A3) — recuperación y cambio de contraseña.
 *
 * Seguridad:
 *  - sendResetLink es SILENCIOSO (REGLA-011): rate limit por email y respuesta
 *    idéntica exista o no el email / se exceda o no el límite — no revela nada.
 *  - reset (REGLA-010) invalida TODAS las sesiones del usuario; change (REGLA-009)
 *    invalida las OTRAS, manteniendo la actual. Con SESSION_DRIVER=database
 *    (ADR-0021) esto es un DELETE real sobre la tabla `sessions`.
 *  - Un reset con token inválido NO audita ni borra sesiones (no hubo reset).
 */
class PasswordService
{
    /** Intentos de envío de reset link por email antes de bloquear (REGLA-011). */
    public const RESET_MAX_ATTEMPTS = 3;

    /** Ventana del rate limit, en segundos (1 hora). */
    public const RESET_DECAY_SECONDS = 3600;

    public function __construct(
        private readonly AuthAuditService $audit,
    ) {}

    /**
     * Envía el link de recuperación SI el email existe y no se excedió el rate
     * limit. Silencioso: siempre void, sin pistas sobre existencia ni límite.
     */
    public function sendResetLink(string $email): void
    {
        $key = 'pwd-reset:'.sha1(strtolower($email));

        RateLimiter::attempt(
            $key,
            self::RESET_MAX_ATTEMPTS,
            fn () => Password::sendResetLink(['email' => $email]),
            self::RESET_DECAY_SECONDS,
        );
        // attempt() devuelve false si se excede el límite: no se envía, mismo
        // observable. Si el email no existe, sendResetLink no notifica a nadie.
    }

    /**
     * Restablece la contraseña con un token válido, invalida TODAS las sesiones
     * del usuario (REGLA-010) y audita. Si el token es inválido/expirado, lanza
     * y NO deja rastro de éxito.
     */
    public function reset(array $credentials): void
    {
        DB::transaction(function () use ($credentials) {
            $resetUser = null;

            $status = Password::reset($credentials, function (User $user, string $password) use (&$resetUser) {
                $user->password = $password; // cast 'hashed' → se hashea
                $user->save();
                $resetUser = $user;
            });

            if ($status !== Password::PASSWORD_RESET) {
                throw InvalidPasswordResetException::invalid();
            }

            DB::table('sessions')->where('user_id', $resetUser->id)->delete();

            $this->audit->record('password_reset', $resetUser->id);
        });
    }

    /**
     * Cambia la contraseña verificando la actual (Hash::check) y que la nueva sea
     * distinta (REGLA-012). Invalida las OTRAS sesiones del usuario manteniendo la
     * actual (REGLA-009) y audita.
     */
    public function change(User $user, string $current, string $new): void
    {
        if (! Hash::check($current, $user->password)) {
            throw IncorrectCurrentPasswordException::make();
        }

        if ($new === $current) {
            throw NewPasswordSameAsCurrentException::make();
        }

        DB::transaction(function () use ($user, $new) {
            $user->password = $new; // cast 'hashed' → se hashea
            $user->save();

            DB::table('sessions')
                ->where('user_id', $user->id)
                ->where('id', '!=', session()->getId())
                ->delete();

            $this->audit->record('password_changed', $user->id);
        });
    }
}
