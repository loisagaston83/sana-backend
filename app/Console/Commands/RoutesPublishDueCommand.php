<?php

namespace App\Console\Commands;

use App\Exceptions\Logistica\RouteTransitionException;
use App\Models\Route;
use App\Services\Logistica\RouteService;
use Carbon\Carbon;
use Illuminate\Console\Command;

/**
 * routes:publish-due (ADR-0024) — publica automáticamente las rutas draft que entran
 * en la ventana de 24h previas a su ejecución. Reutiliza la guarda de
 * RouteService::assertPublishable; si una ruta no la cumple (sin chofer, CAA vencido,
 * incompatibilidad), queda en draft señalada para revisión del Admin (FR-016), no se
 * fuerza. Idempotente: sólo toca filas en draft. Agendado horario en console.php.
 */
class RoutesPublishDueCommand extends Command
{
    protected $signature = 'routes:publish-due';

    protected $description = 'Publica las rutas en borrador dentro de la ventana de 24h (lock window)';

    public function handle(RouteService $routes): int
    {
        // Ventana: rutas cuya fecha de ejecución es hoy o mañana (dentro de las 24h).
        $cutoff = Carbon::today()->addDay()->toDateString();

        $due = Route::withoutGlobalScope('operator')
            ->where('status', Route::STATUS_DRAFT)
            ->whereDate('scheduled_at', '<=', $cutoff)
            ->get();

        $published = 0;
        $flagged = 0;

        foreach ($due as $route) {
            try {
                $routes->assertPublishable($route);
                $route->markPublished();
                $published++;
            } catch (RouteTransitionException) {
                // FR-016: no se fuerza; queda en draft para revisión del Administrativo.
                $flagged++;
            }
        }

        $this->info("Rutas publicadas: {$published}. En revisión (no publicables): {$flagged}.");

        return self::SUCCESS;
    }
}
