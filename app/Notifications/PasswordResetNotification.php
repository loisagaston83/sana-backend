<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * PasswordResetNotification (T04-C) — mail de reset con link real al SPA.
 *
 * Reemplaza el default `Illuminate\Auth\Notifications\ResetPassword` vía el
 * override `User::sendPasswordResetNotification()`. Recibe el token del broker y
 * arma {frontend_url}/restablecer-password?token=PLANO&email=EMAIL (email tomado
 * del notifiable; el SPA y ResetPasswordRequest necesitan token Y email).
 */
class PasswordResetNotification extends Notification
{
    public function __construct(
        public readonly string $token,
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
        $url = config('app.frontend_url').'/restablecer-password?'.http_build_query([
            'token' => $this->token,
            'email' => $notifiable->email,
        ]);

        return (new MailMessage)
            ->subject('Restablecé tu contraseña')
            ->greeting('¡Hola!')
            ->line('Recibimos un pedido para restablecer la contraseña de tu cuenta en SANA.')
            ->action('Restablecer contraseña', $url)
            ->line('Si no lo pediste, podés ignorar este mensaje: tu contraseña no va a cambiar.');
    }
}
