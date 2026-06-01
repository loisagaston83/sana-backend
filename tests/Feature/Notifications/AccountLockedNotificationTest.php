<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\AccountLockedNotification;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * AccountLockedNotification (T04-C) — aviso de bloqueo temporal. SIN link: solo
 * informa + muestra la hora de desbloqueo (desde el lockedUntil del constructor).
 * Se valida con toMail() directo (no envía).
 *
 * La copy definitiva agrega la recomendación de restablecer contraseña: es el
 * discriminador frente al stub provisional.
 */
class AccountLockedNotificationTest extends TestCase
{
    #[Test]
    public function to_mail_tiene_subject_hora_de_desbloqueo_y_sin_link(): void
    {
        $lockedUntil = Carbon::create(2026, 6, 1, 14, 30);

        $mail = (new AccountLockedNotification($lockedUntil))->toMail(new User);
        $body = implode(' ', array_merge($mail->introLines, $mail->outroLines));

        $this->assertSame('Tu cuenta fue bloqueada temporalmente', $mail->subject);
        $this->assertStringContainsString('14:30', $body);
        $this->assertStringContainsString('01/06/2026', $body);
        $this->assertNull($mail->actionUrl, 'el aviso de bloqueo no lleva link');
    }

    #[Test]
    public function to_mail_recomienda_restablecer_password(): void
    {
        $mail = (new AccountLockedNotification(Carbon::create(2026, 6, 1, 14, 30)))->toMail(new User);
        $body = implode(' ', array_merge($mail->introLines, $mail->outroLines));

        $this->assertStringContainsString('restablecer tu contraseña', $body);
    }
}
