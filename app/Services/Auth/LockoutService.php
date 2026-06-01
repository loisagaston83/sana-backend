<?php

namespace App\Services\Auth;

use App\Models\User;
use App\Notifications\AccountLockedNotification;
use Illuminate\Support\Carbon;

/**
 * LockoutService (T04-A1) — política de bloqueo por intentos fallidos de login.
 *
 * Tras MAX_ATTEMPTS intentos fallidos consecutivos la cuenta queda bloqueada
 * durante LOCK_MINUTES. El umbral es EXACTO: el intento que lleva el contador a
 * MAX_ATTEMPTS dispara el bloqueo (de 4→5 con MAX=5); los anteriores no.
 *
 * Opera sobre las columnas `failed_login_attempts` (unsignedInteger) y
 * `locked_until` (timestamp nullable) de `users` (T01). No hay dependencias:
 * AuthService (T04-A3) lo orquesta en el flujo de login.
 */
class LockoutService
{
    /** Intentos fallidos que disparan el bloqueo. */
    public const MAX_ATTEMPTS = 5;

    /** Duración del bloqueo, en minutos. */
    public const LOCK_MINUTES = 15;

    /**
     * Registra un intento fallido. Si el contador alcanza MAX_ATTEMPTS, bloquea
     * la cuenta por LOCK_MINUTES y notifica al usuario.
     */
    public function increment(User $user): void
    {
        $user->failed_login_attempts = (int) $user->failed_login_attempts + 1;

        // Bloqueo: con `>=` el locked_until se (re)afirma mientras el contador esté
        // en el umbral o por encima — reafirmarlo no hace daño.
        $isLockedOut = $user->failed_login_attempts >= self::MAX_ATTEMPTS;

        // Notificación: SOLO en el cruce EXACTO del umbral, para no re-notificar si
        // increment se llamara con el contador ya en ≥ MAX_ATTEMPTS (no dependemos
        // de que el caller chequee isLocked antes).
        $justCrossedThreshold = $user->failed_login_attempts === self::MAX_ATTEMPTS;

        if ($isLockedOut) {
            $user->locked_until = now()->addMinutes(self::LOCK_MINUTES);
        }

        $user->save();

        if ($justCrossedThreshold) {
            $user->notify(new AccountLockedNotification($user->locked_until));
        }
    }

    /**
     * ¿La cuenta está bloqueada AHORA? True solo si `locked_until` existe y es
     * futuro; un bloqueo expirado (locked_until pasado) cuenta como no bloqueado.
     */
    public function isLocked(User $user): bool
    {
        if ($user->locked_until === null) {
            return false;
        }

        return Carbon::parse($user->locked_until)->isFuture();
    }

    /**
     * Limpia el estado de bloqueo (login exitoso): contador a 0 y locked_until a
     * null.
     */
    public function reset(User $user): void
    {
        $user->failed_login_attempts = 0;
        $user->locked_until = null;
        $user->save();
    }
}
