<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource liviano para el listado de sucursales de un generador (operador activo).
 * Forma según contracts/generators.md (GET /generators/{uuid}/sucursales). lat/long
 * son string decimal (la columna no se castea).
 */
class SucursalResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'alias' => $this->alias,
            'address_street' => $this->address_street,
            'address_number' => $this->address_number,
            'address_city' => $this->address_city,
            'address_province' => $this->address_province,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'jurisdiction' => $this->jurisdiction,
            'active' => $this->active,
            'responsibles_count' => $this->responsibles_count ?? 0,
        ];
    }
}
