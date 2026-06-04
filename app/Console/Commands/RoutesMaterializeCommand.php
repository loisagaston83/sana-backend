<?php

namespace App\Console\Commands;

use App\Services\Logistica\RouteMaterializationService;
use Illuminate\Console\Command;

/**
 * routes:materialize (ADR-0024) — genera rutas draft desde las plantillas activas
 * dentro del horizonte. Idempotente. Agendado a diario en routes/console.php.
 */
class RoutesMaterializeCommand extends Command
{
    protected $signature = 'routes:materialize';

    protected $description = 'Genera rutas en borrador desde las plantillas recurrentes activas (idempotente)';

    public function handle(RouteMaterializationService $materializer): int
    {
        $created = $materializer->materialize();

        $this->info("Rutas materializadas: {$created}");

        return self::SUCCESS;
    }
}
