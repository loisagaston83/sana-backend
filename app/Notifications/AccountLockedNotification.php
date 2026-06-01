<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Carbon;

/**
 * STUB T04-A1: canal mail declarado + toMail mínimo; contenido final en T04-C.
 *
 * Se encola desde LockoutService::increment() al cruzar el umbral de intentos
 * fallidos. La firma del constructor (recibe el `locked_until`) queda fija para
 * que T04-C reutilice la clase sin cambiarla, reemplazando solo el diseño/copy
 * del mail.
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
            ->line('Detectamos varios intentos fallidos de inicio de sesión, por lo que tu cuenta quedó bloqueada temporalmente por seguridad.')
            ->line('Podrás volver a intentar a partir de las '.$this->lockedUntil->format('H:i').' del '.$this->lockedUntil->format('d/m/Y').'.');
    }
}
