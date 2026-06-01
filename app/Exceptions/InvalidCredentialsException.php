<?php

namespace App\Exceptions;

use RuntimeException;

/**
 * Credenciales inválidas en el login. Mensaje GENÉRICO y deliberadamente
 * compartido (REGLA-005): se usa para usuario inexistente, password incorrecta
 * Y cuenta suspendida. Que los tres casos lancen el MISMO tipo y mensaje es lo
 * que impide revelar existencia/estado de la cuenta a quien no tiene la credencial.
 *
 * Mismo patrón de excepción de dominio (RuntimeException + static factory, sin
 * mapeo HTTP propio → 401 en T04-E).
 */
class InvalidCredentialsException extends RuntimeException
{
    public static function make(): self
    {
        return new self('Invalid credentials.');
    }
}
