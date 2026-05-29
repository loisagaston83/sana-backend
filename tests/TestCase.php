<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // owen-it deshabilita la auditoría en consola por default (audit.console=false).
        // Como los tests corren en consola, la activamos en memoria SOLO para la suite
        // (sin publicar config/audit.php) para poder verificar el audit trail (ADR-0015).
        config(['audit.console' => true]);
    }
}
