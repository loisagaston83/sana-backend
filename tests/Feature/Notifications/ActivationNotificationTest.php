<?php

namespace Tests\Feature\Notifications;

use App\Models\User;
use App\Notifications\ActivationNotification;
use App\Services\Auth\ActivationService;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * ActivationNotification (T04-C) — el mail de activación lleva un link real al SPA
 * con el token PLANO. Se valida construyendo el MailMessage con toMail() directo
 * (no envía; el driver sigue siendo log/array).
 *
 * La vigencia mencionada en la copy se asserta leyendo ActivationService::TTL_HOURS
 * (constante reutilizable) para no hardcodear el número y evitar drift con el TTL.
 */
class ActivationNotificationTest extends TestCase
{
    #[Test]
    public function to_mail_arma_action_con_link_al_spa_y_token_plano(): void
    {
        $plain = 'PLAINTOKEN123';

        $mail = (new ActivationNotification($plain))->toMail(new User);

        $expectedUrl = config('app.frontend_url').'/activar?'.http_build_query(['token' => $plain]);

        $this->assertSame('Activá tu cuenta', $mail->subject);
        $this->assertSame('Activar mi cuenta', $mail->actionText);
        $this->assertSame($expectedUrl, $mail->actionUrl);
    }

    #[Test]
    public function to_mail_menciona_la_vigencia_segun_el_ttl(): void
    {
        $mail = (new ActivationNotification('x'))->toMail(new User);

        $body = implode(' ', array_merge($mail->introLines, $mail->outroLines));

        $this->assertStringContainsString(ActivationService::TTL_HOURS.' horas', $body);
    }
}
