<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza en el cambio de contraseña cuando la nueva contraseña es igual a la
 * actual (REGLA-012: nuevo ≠ actual). Mismo patrón de excepción de dominio
 * (RuntimeException + static factory, sin mapeo HTTP propio → T04-E).
 */
class NewPasswordSameAsCurrentException extends RuntimeException
{
    public static function make(): self
    {
        return new self('The new password must be different from the current password.');
    }
}
