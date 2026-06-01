<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * AccountLockedNotification (T04-C) — aviso de bloqueo temporal de cuenta.
 *
 * Se encola desde LockoutService::increment() al cruzar el umbral de intentos
 * fallidos. Recibe el `locked_until` (Carbon) y muestra la hora de desbloqueo.
 * No lleva link (es solo un aviso). La firma del constructor es fija (lockedUntil).
 */
class AccountLockedNotification extends Notification
{
    public function __construct(
        public readonly Carbon $lockedUntil,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Tu cuenta fue bloqueada temporalmente')
            ->greeting('Hola')
            ->line('Detectamos varios intentos fallidos de inicio de sesión, así que bloqueamos tu cuenta temporalmente por seguridad.')
            ->line('Vas a poder volver a intentar a partir de las '.$this->lockedUntil->format('H:i').' del '.$this->lockedUntil->format('d/m/Y').'.')
            ->line('Si no fuiste vos, te recomendamos restablecer tu contraseña apenas puedas ingresar.');
    }
}
