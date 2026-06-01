<?php

namespace Tests\Feature\Config;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * config('app.frontend_url') (T04-C) — base de URL del SPA para los links de los
 * mails de auth (activación / reset).
 *
 * Hallazgo: Laravel 12 YA trae `app.frontend_url` como default del framework
 * (vendor/laravel/framework/config/app.php), pero ese default lee la env
 * `FRONTEND_URL` — NO la convención del proyecto `APP_FRONTEND_URL` (.env.example).
 * Por eso el binding del proyecto debe vivir explícito en config/app.php.
 *
 * Este test es determinístico (independiente de `.env`): setea un sentinel en
 * APP_FRONTEND_URL y verifica que NUESTRO config/app.php lo lea. Hoy nuestro
 * archivo no define la clave, así que el valor cae al default del framework
 * (que lee FRONTEND_URL) → el test falla por MISMATCH de valor, no por null.
 */
class FrontendUrlConfigTest extends TestCase
{
    #[Test]
    public function frontend_url_lee_la_env_del_proyecto_app_frontend_url(): void
    {
        $this->assertFalse(
            $this->app->configurationIsCached(),
            'la config no debe estar cacheada: este test re-evalúa config/app.php'
        );

        $sentinel = 'http://sentinel.test';

        // env() de Laravel lee de $_ENV/$_SERVER (adapters por default), no de putenv.
        $previousEnv = $_ENV['APP_FRONTEND_URL'] ?? null;
        $previousServer = $_SERVER['APP_FRONTEND_URL'] ?? null;
        putenv("APP_FRONTEND_URL={$sentinel}");
        $_ENV['APP_FRONTEND_URL'] = $sentinel;
        $_SERVER['APP_FRONTEND_URL'] = $sentinel;

        try {
            // Default del framework ya resuelto en boot (lee FRONTEND_URL → no ve el sentinel).
            $frameworkDefault = config('app.frontend_url');

            // Re-evaluá SOLO nuestro config/app.php con el sentinel activo, overlayeado
            // sobre el default del framework (emula el merge del LoadConfiguration).
            $ourConfig = require base_path('config/app.php');
            $resolved = $ourConfig['frontend_url'] ?? $frameworkDefault;

            $this->assertSame(
                $sentinel,
                $resolved,
                "config/app.php debe bindear APP_FRONTEND_URL; hoy no define la clave y queda el default del framework ({$frameworkDefault})"
            );
        } finally {
            putenv('APP_FRONTEND_URL'.($previousEnv === null ? '' : "={$previousEnv}"));
            if ($previousEnv === null) {
                unset($_ENV['APP_FRONTEND_URL']);
            } else {
                $_ENV['APP_FRONTEND_URL'] = $previousEnv;
            }
            if ($previousServer === null) {
                unset($_SERVER['APP_FRONTEND_URL']);
            } else {
                $_SERVER['APP_FRONTEND_URL'] = $previousServer;
            }
        }
    }
}
