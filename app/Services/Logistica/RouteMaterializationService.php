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
     * Genera las rutas draft de TODAS las plantillas activas dentro del horizonte desde
     * `$from` (default hoy). Lo usa el comando routes:materialize (batch diario).
     * Devuelve la cantidad de rutas creadas.
     */
    public function materialize(?Carbon $from = null): int
    {
        $templates = RouteTemplate::withoutGlobalScope('operator')
            ->where('active', true)
            ->get();

        $created = 0;

        foreach ($templates as $template) {
            $created += $this->materializeTemplate($template, $from);
        }

        return $created;
    }

    /**
     * Materializa las rutas draft de UNA plantilla dentro del horizonte (ADR-0030).
     * Acotado e idempotente: lo reusan tanto el batch como la materialización eager al
     * crear/editar/reactivar la plantilla, por lo que es seguro llamarlo varias veces.
     * Solo AGREGA rutas para fechas que aún no existen (unique template_id+scheduled_at);
     * nunca toca rutas ya materializadas (FR-014). Una plantilla inactiva no genera nada.
     */
    public function materializeTemplate(RouteTemplate $template, ?Carbon $from = null): int
    {
        if (! $template->active) {
            return 0;
        }

        $from = ($from ?? Carbon::today())->copy()->startOfDay();
        $days = $template->recurrence['days_of_week'] ?? [];

        // Recarga las paradas: el caller eager (syncStops) trae la relación ya cargada
        // con el estado anterior al replace.
        $template->load('stops');

        $created = 0;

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

        return $created;
    }
}
