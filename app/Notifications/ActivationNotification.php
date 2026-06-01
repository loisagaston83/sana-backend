<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * STUB T04-A2: canal mail + toMail mínimo; contenido final en T04-C.
 *
 * Se encola desde ActivationService::generate(). Recibe el token PLANO (el único
 * lugar donde viaja sin hashear): T04-C lo usará para construir el link de
 * activación real. La firma del constructor queda fija para que C la reutilice.
 */
class ActivationNotification extends Notification
{
    public function __construct(
        public readonly string $plainToken,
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
            ->subject('Activá tu cuenta')
            ->line('Tu cuenta fue creada. Activala para definir tu contraseña.')
            ->line('Token de activación: '.$this->plainToken);
    }
}
