<?php

namespace Tests\Unit\Auth;

use App\Exceptions\AccountLockedException;
use Carbon\CarbonInterface;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Unit de AccountLockedException (E1b). La excepción debe TRANSPORTAR el
 * locked_until del usuario para que el Handler (E2) materialice
 * errors.locked_until. Acá solo se verifica el transporte: el Carbon viaja
 * crudo, sin formatear (->format('c') es trabajo del Handler en E2).
 */
class AccountLockedExceptionTest extends TestCase
{
    #[Test]
    public function make_transporta_el_locked_until(): void
    {
        $lockedUntil = now()->addMinutes(15);

        $e = AccountLockedException::make($lockedUntil);

        $this->assertInstanceOf(
            CarbonInterface::class,
            $e->lockedUntil(),
            'lockedUntil() debe devolver un Carbon'
        );
        $this->assertTrue(
            $lockedUntil->equalTo($e->lockedUntil()),
            'lockedUntil() debe devolver el mismo instante pasado a make()'
        );
    }
}
