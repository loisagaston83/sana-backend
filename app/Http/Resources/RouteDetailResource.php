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
            'stops' => $this->stops->map(fn ($stop) => [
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
            ])->all(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
