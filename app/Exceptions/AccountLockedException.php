<?php

namespace App\Exceptions;

use Carbon\Carbon;
use Carbon\CarbonInterface;
use RuntimeException;

/**
 * Se lanza en el login cuando la cuenta está bloqueada por intentos fallidos
 * (LockoutService::isLocked). El intento se rechaza SIN validar la password y
 * SIN volver a incrementar el contador (el bloqueo ya se auditó al cruzarse el
 * umbral en LockoutService, T04-A1).
 *
 * Transporta el `locked_until` (Carbon crudo, sin formatear) para que el Handler
 * (T04-E2) lo materialice en `errors.locked_until`. El formateo a ISO8601
 * (->format('c')) es responsabilidad del Handler, no de la excepción.
 */
class AccountLockedException extends RuntimeException
{
    private function __construct(
        private readonly CarbonInterface $lockedUntil,
    ) {
        parent::__construct('Account is temporarily locked. Try again later.');
    }

    public static function make(Carbon $lockedUntil): self
    {
        return new self($lockedUntil);
    }

    public function lockedUntil(): CarbonInterface
    {
        return $this->lockedUntil;
    }
}
