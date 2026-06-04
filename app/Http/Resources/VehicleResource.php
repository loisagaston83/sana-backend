<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource liviano y plano para el index de vehiculos (U-1a, operador activo).
 * Expone uuid (id de API, ADR-0007) mas los datos base de la flota. NO incluye
 * allowed_states, vencimientos (CAA/seguro/VTV) ni notes — eso es del detalle, no
 * del index. max_capacity_kg viaja como string decimal (la columna no se castea).
 */
class VehicleResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'plate' => $this->plate,
            'brand' => $this->brand,
            'model' => $this->model,
            'year' => $this->year,
            'vehicle_type' => $this->vehicle_type,
            'max_capacity_kg' => $this->max_capacity_kg,
            'status' => $this->status,
        ];
    }
}
