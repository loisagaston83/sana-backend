<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource liviano y plano para el index de plantas (U-1a, operador activo).
 * Expone uuid (id de API, ADR-0007) + nombre, ciudad, provincia y estado operativo.
 * NO incluye address_street/number, latitude/longitude ni residueTypes — eso es del
 * detalle, no del index. `active` viaja como boolean (cast del modelo).
 */
class PlantResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'address_city' => $this->address_city,
            'address_province' => $this->address_province,
            'active' => $this->active,
        ];
    }
}
