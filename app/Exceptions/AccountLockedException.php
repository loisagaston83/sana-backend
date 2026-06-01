<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Se lanza en el login cuando la cuenta está bloqueada por intentos fallidos
 * (LockoutService::isLocked). El intento se rechaza SIN validar la password y
 * SIN volver a incrementar el contador (el bloqueo ya se auditó al cruzarse el
 * umbral en LockoutService, T04-A1).
 *
 * Mismo patrón de excepción de dominio (RuntimeException + static factory, sin
 * mapeo HTTP propio → 401 + locked_until en errors, en T04-E).
 */
class AccountLockedException extends RuntimeException
{
    public static function make(): self
    {
        return new self('Account is temporarily locked. Try again later.');
    }
}
