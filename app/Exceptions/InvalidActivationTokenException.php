<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza cuando un token de activación no es utilizable: inexistente, ya usado
 * o expirado. El mensaje es GENÉRICO a propósito — no distingue el motivo para no
 * dar pistas a un atacante sobre el estado del token.
 *
 * Mismo patrón que CrossTenantAssignmentException (excepción de dominio sobre
 * RuntimeException, sin mapeo HTTP propio): el mapeo a 422 se hace en el controller
 * de auth (T04-E).
 */
class InvalidActivationTokenException extends RuntimeException
{
    public static function invalid(): self
    {
        return new self('The activation token is invalid or has expired.');
    }
}
