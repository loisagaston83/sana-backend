<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando un intento de reset de contraseña falla por token inválido o
 * expirado (Password::reset devolvió un status distinto de PASSWORD_RESET).
 * Mensaje genérico (no distingue inválido vs expirado). Mismo patrón que
 * InvalidActivationTokenException: sin mapeo HTTP propio (se mapea a 422 en T04-E).
 */
class InvalidPasswordResetException extends RuntimeException
{
    public static function invalid(): self
    {
        return new self('The password reset token is invalid or has expired.');
    }
}
