<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de DETALLE de Route (show/store/update/publish/close). Expone el ciclo de
 * vida completo y las paradas con datos de la sucursal (lo que consume la PWA en
 * SANA-4). lat/long de la sucursal son string decimal (la columna no se castea).
 */
class RouteDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $pickups = $this->pickups; // cargados en RouteService::findForActiveOperator

        $total = $this->stops->count();
        $completed = $pickups->where('status', 'completed')->count();
        $cancelled = $pickups->where('status', 'cancelled')->count();
        $done = $completed + $cancelled;

        return [
            'uuid' => $this->uuid,
            'scheduled_at' => $this->scheduled_at?->toDateString(),
            'status' => $this->status,
            'from_template' => $this->template_id !== null,
            'template_uuid' => $this->template?->uuid,
            'plant' => $this->plant ? ['uuid' => $this->plant->uuid, 'name' => $this->plant->name] : null,
            'driver' => $this->driver ? [
                'uuid' => $this->driver->uuid,
                'name' => trim($this->driver->first_name.' '.$this->driver->last_name),
            ] : null,
            'vehicle' => $this->vehicle ? ['uuid' => $this->vehicle->uuid, 'plate' => $this->vehicle->plate] : null,
            'notes' => $this->notes,
            'published_at' => $this->published_at?->toIso8601String(),
            'started_at' => $this->started_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'closed_at' => $this->closed_at?->toIso8601String(),
            // Progreso del chofer (SANA-4): paradas resueltas (completadas + canceladas)
            // sobre el total planificado. Refleja el último sync, no la posición GPS.
            'progress' => [
                'total' => $total,
                'completed' => $completed,
                'cancelled' => $cancelled,
                'done' => $done,
                'pending' => max(0, $total - $done),
                'percent' => $total > 0 ? (int) round(min($done, $total) / $total * 100) : 0,
            ],
            'stops' => $this->stops->map(function ($stop) use ($pickups) {
                // Pickup de esta parada (match por sucursal). Si hubiera más de uno,
                // prioriza el estado terminal: completado > cancelado > el más reciente.
                $pickup = $pickups
                    ->where('sucursal_id', $stop->sucursal_id)
                    ->sortByDesc(fn ($p) => match ($p->status) {
                        'completed' => 2,
                        'cancelled' => 1,
                        default => 0,
                    })
                    ->first();

                return [
                    'uuid' => $stop->uuid,
                    'sequence_order' => $stop->sequence_order,
                    'estimated_duration_min' => $stop->estimated_duration_min,
                    'sucursal' => $stop->sucursal ? [
                        'uuid' => $stop->sucursal->uuid,
                        'alias' => $stop->sucursal->alias,
                        'latitude' => $stop->sucursal->latitude,
                        'longitude' => $stop->sucursal->longitude,
                        'pickup_window' => $stop->sucursal->pickup_window,
                    ] : null,
                    'pickup' => $pickup ? [
                        'uuid' => $pickup->uuid,
                        'status' => $pickup->status,
                        'code' => $pickup->code,
                        'arrived_at' => $pickup->arrived_at?->toIso8601String(),
                        'completed_at' => $pickup->completed_at?->toIso8601String(),
                        'cancellation_reason' => $pickup->cancellation_reason,
                        'bag_count' => (int) $pickup->items->sum('bag_count'),
                        'declared_weight_kg' => (float) $pickup->items->sum('declared_weight_kg'),
                        // ¿ya se emitió el PDF del troquel? (el job F5 lo setea asíncrono)
                        'troquel_available' => $pickup->troquel_pdf_url !== null,
                    ] : null,
                ];
            })->all(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
