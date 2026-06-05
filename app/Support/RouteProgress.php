<?php

namespace App\Support;

use App\Models\Pickup;
use App\Models\Route;

/**
 * Progreso del chofer en una ruta (SANA-4/5), medido en PARADAS RESUELTAS sobre paradas
 * planificadas — NO en pickups crudos. Una parada está resuelta si tiene al menos un pickup
 * (completado o cancelado) para su sucursal; si hay varios pickups en la misma parada
 * (recapturas, cancelado + rehecho) cuenta UNA sola vez. Así `completed + cancelled` nunca
 * supera `total` y el porcentaje es consistente con los badges por parada del detalle.
 *
 * Requiere `route.stops` y `route.pickups` cargados (eager load en el service).
 */
class RouteProgress
{
    /**
     * @return array{total:int, completed:int, cancelled:int, done:int, pending:int, percent:int}
     */
    public static function for(Route $route): array
    {
        $stops = $route->stops;
        $pickups = $route->pickups;

        $total = $stops->count();
        $completed = 0;
        $cancelled = 0;

        foreach ($stops as $stop) {
            $stopPickups = $pickups->where('sucursal_id', $stop->sucursal_id);

            // Preferencia: si la parada tiene algún pickup completado, cuenta como completada
            // (aunque también haya uno cancelado previo); si no, cancelada; si no, pendiente.
            if ($stopPickups->firstWhere('status', Pickup::STATUS_COMPLETED) !== null) {
                $completed++;
            } elseif ($stopPickups->firstWhere('status', Pickup::STATUS_CANCELLED) !== null) {
                $cancelled++;
            }
        }

        $done = $completed + $cancelled;

        return [
            'total' => $total,
            'completed' => $completed,
            'cancelled' => $cancelled,
            'done' => $done,
            'pending' => max(0, $total - $done),
            'percent' => $total > 0 ? (int) round($done / $total * 100) : 0,
        ];
    }
}
