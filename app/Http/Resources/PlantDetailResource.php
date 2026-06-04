<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de DETALLE de Planta (show/store/update). A diferencia de PlantResource
 * (index liviano, 5 claves), expone la direccion completa, las coordenadas WGS84 y
 * los timestamps. lat/long son string decimal (la columna no se castea).
 */
class PlantDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'address_street' => $this->address_street,
            'address_number' => $this->address_number,
            'address_city' => $this->address_city,
            'address_province' => $this->address_province,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'active' => $this->active,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
