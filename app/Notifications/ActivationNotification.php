<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * ActivationNotification (T04-C) — mail de activación con link real al SPA.
 *
 * Se encola desde ActivationService::generate(). Recibe el token PLANO (el único
 * lugar donde viaja sin hashear) y arma el link {frontend_url}/activar?token=PLANO.
 * La firma del constructor es fija (plainToken).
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
        $url = config('app.frontend_url').'/activar?'.http_build_query([
            'token' => $this->plainToken,
        ]);

        return (new MailMessage)
            ->subject('Activá tu cuenta')
            ->greeting('¡Hola!')
            ->line('Tu cuenta en SANA fue creada. Para empezar a usarla, activala y definí tu contraseña.')
            ->action('Activar mi cuenta', $url)
            ->line('El enlace vence en 48 horas. Si no esperabas este mensaje, podés ignorarlo.');
    }
}
