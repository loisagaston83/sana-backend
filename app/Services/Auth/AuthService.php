<?php

namespace App\Services\Auth;

use App\Exceptions\AccountLockedException;
use App\Exceptions\AccountNotActivatedException;
use App\Exceptions\InvalidCredentialsException;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

/**
 * AuthService (T04-A4) — orquesta el login y el logout. NO crea mecanismos nuevos:
 * delega el lockout en LockoutService (A1) y la auditoría en AuthAuditService (B).
 *
 * Orden de chequeos del login (decisión de seguridad FIJA, REGLA-005):
 *   1. buscar user por email; si no existe → InvalidCredentialsException (genérico).
 *   2. si está bloqueado → AccountLockedException (sin validar password).
 *   3. validar la PASSWORD antes que el estado: si es incorrecta → increment +
 *      audita login_failed + InvalidCredentialsException.
 *   4. SOLO con password correcta se evalúa el estado:
 *        - suspended → InvalidCredentialsException (MISMO tipo+mensaje que credencial
 *          incorrecta: no revela el estado). No incrementa lockout (la credencial era
 *          correcta); audita el rechazo como login_failed.
 *        - pending_activation → AccountNotActivatedException (mensaje distinto; solo
 *          el dueño con la password correcta llega acá).
 *        - active → éxito: reset lockout, last_login_at, audita login.
 *
 * Razón del orden: chequear estado DESPUÉS de la password evita filtrar
 * existencia/estado de la cuenta a quien no conoce la credencial.
 */
class AuthService
{
    public function __construct(
        private readonly LockoutService $lockout,
        private readonly AuthAuditService $audit,
    ) {}

    public function attempt(string $email, string $password, Request $request): User
    {
        $user = User::where('email', $email)->first();

        // 1) Usuario inexistente → genérico.
        if ($user === null) {
            throw InvalidCredentialsException::make();
        }

        // 2) Bloqueado → rechazo sin validar password (ya auditado en A1).
        // locked_until es Carbon (cast en User, E1a) y no-null acá: isLocked lo garantiza.
        if ($this->lockout->isLocked($user)) {
            throw AccountLockedException::make($user->locked_until);
        }

        // 3) Password ANTES del estado.
        if (! Hash::check($password, (string) $user->password)) {
            $this->lockout->increment($user);
            $this->audit->record('login_failed', $user->id, ['attempted_email' => $email]);

            throw InvalidCredentialsException::make();
        }

        // 4) Password correcta → recién acá el estado de la cuenta.
        if ($user->status === 'suspended') {
            // REGLA-005: indistinguible de credencial incorrecta. Credencial correcta
            // → no se incrementa lockout. Se audita el rechazo (rastro interno).
            $this->audit->record('login_failed', $user->id, [
                'attempted_email' => $email,
                'reason' => 'suspended',
            ]);

            throw InvalidCredentialsException::make();
        }

        if ($user->status === 'pending_activation') {
            throw AccountNotActivatedException::make();
        }

        // status active → éxito.
        $this->lockout->reset($user);
        $user->last_login_at = now();
        $user->save();
        $this->audit->record('login', $user->id);

        // Establece la sesión SPA (guard web/session, habilitado por statefulApi).
        // Solo se alcanza tras TODAS las validaciones de éxito → un error nunca autentica.
        Auth::login($user);

        return $user;
    }

    /**
     * Cierra la sesión actual de forma segura (invalida + regenera token CSRF) y
     * audita el evento. Lee el id del usuario antes de invalidar.
     */
    public function logout(Request $request): void
    {
        $userId = $request->user()?->id;

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        $this->audit->record('logout', $userId);
    }
}
