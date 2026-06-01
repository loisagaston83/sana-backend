<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\PasswordResetNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PasswordResetNotification (T04-C) — notification PROPIA del reset (reemplaza el
 * default ResetPassword de Laravel). Arma un link al SPA con token Y email (el
 * SPA y ResetPasswordRequest necesitan ambos). Email tomado del notifiable.
 *
 * El disparo se cablea vía User::sendPasswordResetNotification() (override): el
 * broker de Laravel lo invoca con el token al enviar el reset link.
 */
class PasswordResetNotificationTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function to_mail_arma_action_con_link_al_spa_token_y_email(): void
    {
        $user = new User(['email' => 'user@example.com']);

        $mail = (new PasswordResetNotification('TOKEN123'))->toMail($user);

        $expectedUrl = config('app.frontend_url').'/restablecer-password?'.http_build_query([
            'token' => 'TOKEN123',
            'email' => 'user@example.com',
        ]);

        $this->assertSame('Restablecé tu contraseña', $mail->subject);
        $this->assertSame('Restablecer contraseña', $mail->actionText);
        $this->assertSame($expectedUrl, $mail->actionUrl);
    }

    #[Test]
    public function user_dispara_la_notification_propia_en_reset(): void
    {
        Notification::fake();
        $user = User::factory()->create();

        $user->sendPasswordResetNotification('TOKEN');

        Notification::assertSentTo($user, PasswordResetNotification::class);
    }
}
