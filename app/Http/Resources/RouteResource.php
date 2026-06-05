<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource liviano para el index de rutas (operador activo). Datos de cabecera +
 * referencias mínimas (plant/driver/vehicle) + conteo de paradas. El detalle de las
 * paradas vive en RouteDetailResource.
 */
class RouteResource extends JsonResource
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
            'plant' => $this->plant ? ['uuid' => $this->plant->uuid, 'name' => $this->plant->name] : null,
            'driver' => $this->driver ? [
                'uuid' => $this->driver->uuid,
                'name' => trim($this->driver->first_name.' '.$this->driver->last_name),
                // email de la persona vinculada (User): se muestra en la columna Chofer.
                'email' => $this->driver->user?->email,
            ] : null,
            'vehicle' => $this->vehicle ? ['uuid' => $this->vehicle->uuid, 'plate' => $this->vehicle->plate] : null,
            'stops_count' => $this->stops_count ?? $this->stops()->count(),
            'from_template' => $this->template_id !== null,
            'published_at' => $this->published_at?->toIso8601String(),
            // Progreso del chofer para el listado (conteos withCount de RouteService).
            'progress' => $this->routeProgress(),
        ];
    }

    /**
     * Resumen de progreso: paradas resueltas (completadas + canceladas) sobre el total.
     * Usa los withCount del service; si no están, cae a 0 sin romper.
     *
     * @return array<string, int>
     */
    private function routeProgress(): array
    {
        $total = (int) ($this->stops_count ?? 0);
        $completed = (int) ($this->completed_pickups_count ?? 0);
        $cancelled = (int) ($this->cancelled_pickups_count ?? 0);
        $done = $completed + $cancelled;

        return [
            'total' => $total,
            'completed' => $completed,
            'cancelled' => $cancelled,
            'done' => $done,
            'pending' => max(0, $total - $done),
            'percent' => $total > 0 ? (int) round(min($done, $total) / $total * 100) : 0,
        ];
    }
}
