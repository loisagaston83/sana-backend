<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de DETALLE de Sucursal (GET /sucursales/{uuid}). Forma según
 * contracts/generators.md: incluye el generator_uuid padre y los campos completos.
 * business_hours es array (cast del modelo); lat/long son string decimal.
 */
class SucursalDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'generator_uuid' => $this->generator?->uuid,
            'alias' => $this->alias,
            'address_street' => $this->address_street,
            'address_number' => $this->address_number,
            'address_apartment' => $this->address_apartment,
            'address_city' => $this->address_city,
            'address_province' => $this->address_province,
            'address_postal_code' => $this->address_postal_code,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'phone' => $this->phone,
            'contact_email' => $this->contact_email,
            'business_hours' => $this->business_hours,
            'pickup_window' => $this->pickup_window,
            'special_instructions' => $this->special_instructions,
            'jurisdiction' => $this->jurisdiction,
            'active' => $this->active,
            'responsibles_count' => $this->responsibles_count ?? 0,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
