<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza en el cambio de contraseña cuando la contraseña actual provista no
 * coincide con la del usuario (Hash::check falló). Mismo patrón de excepción de
 * dominio (RuntimeException + static factory, sin mapeo HTTP propio → T04-E).
 */
class IncorrectCurrentPasswordException extends RuntimeException
{
    public static function make(): self
    {
        return new self('The current password is incorrect.');
    }
}
