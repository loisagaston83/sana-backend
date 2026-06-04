<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de DETALLE de Vehiculo (show/store/update). A diferencia de
 * VehicleResource (index liviano, 8 claves), expone TODOS los campos: capacidades
 * (allowed_states), documentacion regulatoria (CAA/seguro/VTV) y timestamps.
 *
 * Vencimientos date-only -> 'Y-m-d'; timestamps -> ISO 8601. max_capacity_kg es
 * string decimal (la columna no se castea). allowed_states es array (cast json).
 */
class VehicleDetailResource extends JsonResource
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
            'allowed_states' => $this->allowed_states,
            'caa_number' => $this->caa_number,
            'caa_expires_at' => $this->caa_expires_at?->toDateString(),
            'insurance_expires_at' => $this->insurance_expires_at?->toDateString(),
            'vtv_expires_at' => $this->vtv_expires_at?->toDateString(),
            'status' => $this->status,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
