<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza en el login cuando la cuenta está en `pending_activation` Y la
 * password provista es CORRECTA. El mensaje es distinto de InvalidCredentials a
 * propósito: solo el dueño real (que conoce la password) llega a verlo, así que
 * informar el estado pendiente no filtra nada a un atacante. No ofrece reenvío.
 *
 * Mismo patrón de excepción de dominio (RuntimeException + static factory, sin
 * mapeo HTTP propio → 401/403 en T04-E).
 */
class AccountNotActivatedException extends RuntimeException
{
    public static function make(): self
    {
        return new self('Account is not activated.');
    }
}
