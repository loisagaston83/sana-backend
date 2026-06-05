<?php

namespace App\Http\Resources;

use App\Support\RouteProgress;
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
            // Progreso por PARADAS resueltas (no pickups crudos). Requiere stops+pickups
            // cargados (RouteService::listForActiveOperator los eager-loadea).
            'progress' => RouteProgress::for($this->resource),
        ];
    }
}
