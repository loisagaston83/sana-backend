<?php

namespace App\Services\Logistica;

use App\Models\Route;
use App\Models\RouteStop;
use App\Models\RouteTemplate;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Materialización de rutas concretas desde plantillas recurrentes (ADR-0024). Corre en
 * consola (sin operador bindeado), así que recorre TODAS las plantillas activas y
 * fija el operator_id explícito desde cada plantilla (bypass del global scope con
 * withoutGlobalScope para no depender del contexto de request).
 *
 * Idempotente (FR-013): no crea una ruta para una (plantilla, fecha) que ya existe;
 * el unique (template_id, scheduled_at) es el backstop.
 */
class RouteMaterializationService
{
    /** Horizonte de generación en días (configurable a futuro; P23 diferida). */
    public const HORIZON_DAYS = 14;

    /**
     * Genera las rutas draft de las plantillas activas dentro del horizonte desde
     * `$from` (default hoy). Devuelve la cantidad de rutas creadas.
     */
    public function materialize(?Carbon $from = null): int
    {
        $from = ($from ?? Carbon::today())->copy()->startOfDay();
        $created = 0;

        $templates = RouteTemplate::withoutGlobalScope('operator')
            ->where('active', true)
            ->with('stops')
            ->get();

        foreach ($templates as $template) {
            $days = $template->recurrence['days_of_week'] ?? [];

            for ($i = 0; $i <= self::HORIZON_DAYS; $i++) {
                $date = $from->copy()->addDays($i);

                if (! in_array($date->dayOfWeekIso, $days, true)) {
                    continue;
                }

                $exists = Route::withoutGlobalScope('operator')
                    ->where('template_id', $template->id)
                    ->whereDate('scheduled_at', $date->toDateString())
                    ->exists();

                if ($exists) {
                    continue;
                }

                DB::transaction(function () use ($template, $date) {
                    $route = Route::create([
                        'operator_id' => $template->operator_id,
                        'plant_id' => $template->plant_id,
                        'template_id' => $template->id,
                        'scheduled_at' => $date->toDateString(),
                    ]);

                    foreach ($template->stops as $stop) {
                        RouteStop::create([
                            'route_id' => $route->id,
                            'sucursal_id' => $stop->sucursal_id,
                            'sequence_order' => $stop->sequence_order,
                            'estimated_duration_min' => $stop->estimated_duration_min,
                        ]);
                    }
                });

                $created++;
            }
        }

        return $created;
    }
}
