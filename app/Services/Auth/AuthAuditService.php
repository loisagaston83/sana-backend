<?php

namespace App\Services\Auth;

use OwenIt\Auditing\Models\Audit;

/**
 * AuthAuditService (T04-B) — registra eventos de autenticación en la tabla
 * `audits` mediante Audit::create() DIRECTO, sin la maquinaria de eventos de
 * owen-it (esos eventos cuelgan de un modelo auditable; los de auth no).
 *
 * Convención: auditable_type usa el sentinel 'auth-event' (no es una clase) y
 * auditable_id = id del usuario, o 0 cuando el evento no tiene usuario asociado
 * (p.ej. login_failed con email inexistente). El scope del trail va por `tags`
 * (ADR-0015: audits NO lleva operator_id). Lo consumen AuthService (login/logout/
 * login_failed, T04-A) y PasswordService (password_reset/password_changed).
 */
class AuthAuditService
{
    /**
     * Registra un evento de auth.
     *
     * @param  string  $event  'login' | 'logout' | 'login_failed' | 'password_reset' | 'password_changed'
     * @param  int|null  $userId  id del usuario, o null si el evento no tiene usuario
     * @param  array<string, mixed>  $context  datos extra (p.ej. ['attempted_email' => ...]) → new_values
     */
    public function record(string $event, ?int $userId = null, array $context = []): void
    {
        Audit::create([
            'event' => $event,
            'auditable_type' => 'auth-event',
            'auditable_id' => $userId ?? 0,
            'user_id' => $userId,
            'new_values' => $context,
            'tags' => 'auth',
            'ip_address' => request()->ip(),
            'user_agent' => request()->userAgent(),
            'url' => request()->url(),
        ]);
    }
}
