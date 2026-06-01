<?php

namespace Tests\Feature\Exceptions;

use App\Exceptions\AccountLockedException;
use App\Exceptions\AccountNotActivatedException;
use App\Exceptions\IncorrectCurrentPasswordException;
use App\Exceptions\InvalidActivationTokenException;
use App\Exceptions\InvalidCredentialsException;
use App\Exceptions\InvalidPasswordResetException;
use App\Exceptions\NewPasswordSameAsCurrentException;
use Carbon\Carbon;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;
use Throwable;

/**
 * Handler centralizado (T04-E2a): las excepciones de dominio PLANAS de auth se
 * mapean al envelope canónico { code, message } + su status HTTP
 * (contracts/README.md). AccountLockedException (errors.locked_until) es E2b y
 * NO se cubre acá; CrossTenantAssignmentException (T03) tampoco.
 *
 * Estrategia: ruta stub inline que lanza la excepción + getJson (Accept:
 * application/json → camino API real), espejando el patrón de ResolveOperatorTest
 * y ApiRouteGroupsTest. El test valida el CONTRATO del handler, independiente de
 * qué endpoint real (E3) lance la excepción → sobrevive sin reescritura.
 */
class DomainExceptionHandlerTest extends TestCase
{
    /**
     * Registra una ruta stub que lanza $e y la golpea con getJson.
     */
    private function hitThrowing(Throwable $e): TestResponse
    {
        $uri = '/api/v1/__throw-probe';

        $this->app['router']->get($uri, function () use ($e) {
            throw $e;
        });

        return $this->getJson($uri);
    }

    #[Test]
    public function invalid_credentials_se_mapea_a_401(): void
    {
        // E2a FIJA el contrato de este code string.
        $this->hitThrowing(InvalidCredentialsException::make())
            ->assertStatus(401)
            ->assertJsonFragment(['code' => 'invalid_credentials'])
            ->assertJsonFragment(['message' => 'Invalid credentials.']);
    }

    #[Test]
    public function account_not_activated_se_mapea_a_401(): void
    {
        $this->hitThrowing(AccountNotActivatedException::make())
            ->assertStatus(401)
            ->assertJsonFragment(['code' => 'account_not_activated'])
            ->assertJsonFragment(['message' => 'Account is not activated.']);
    }

    #[Test]
    public function invalid_activation_token_se_mapea_a_422(): void
    {
        $this->hitThrowing(InvalidActivationTokenException::invalid())
            ->assertStatus(422)
            ->assertJsonFragment(['code' => 'invalid_activation_token'])
            ->assertJsonFragment(['message' => 'The activation token is invalid or has expired.']);
    }

    #[Test]
    public function invalid_reset_token_se_mapea_a_422(): void
    {
        $this->hitThrowing(InvalidPasswordResetException::invalid())
            ->assertStatus(422)
            ->assertJsonFragment(['code' => 'invalid_reset_token'])
            ->assertJsonFragment(['message' => 'The password reset token is invalid or has expired.']);
    }

    #[Test]
    public function wrong_current_password_se_mapea_a_422(): void
    {
        $this->hitThrowing(IncorrectCurrentPasswordException::make())
            ->assertStatus(422)
            ->assertJsonFragment(['code' => 'wrong_current_password'])
            ->assertJsonFragment(['message' => 'The current password is incorrect.']);
    }

    #[Test]
    public function same_password_se_mapea_a_422(): void
    {
        $this->hitThrowing(NewPasswordSameAsCurrentException::make())
            ->assertStatus(422)
            ->assertJsonFragment(['code' => 'same_password'])
            ->assertJsonFragment(['message' => 'The new password must be different from the current password.']);
    }

    #[Test]
    public function account_locked_se_mapea_a_401_con_errors_locked_until(): void
    {
        // Instante FIJO (con offset) → assert determinista, sin flake de TZ/sub-segundo.
        $lockedUntil = Carbon::parse('2026-06-01T18:30:00+00:00');

        // E2b FIJA el code "account_locked"; errors.locked_until es ISO8601 con offset.
        $this->hitThrowing(AccountLockedException::make($lockedUntil))
            ->assertStatus(401)
            ->assertJsonFragment(['code' => 'account_locked'])
            ->assertJsonFragment(['message' => 'Account is temporarily locked. Try again later.'])
            ->assertJsonPath('errors.locked_until', $lockedUntil->format('c'));
    }
}
