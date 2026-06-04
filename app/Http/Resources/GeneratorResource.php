<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource liviano y plano para el index de generadores (U-1a, operador activo,
 * decision P1). Expone solo lo que la grilla necesita: uuid (id de API, ADR-0007)
 * mas los datos base del generador. NO incluye satelites (sucursales/responsibles)
 * ni conteos — eso es del detalle, no del index.
 */
class GeneratorResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'business_name' => $this->business_name,
            'cuit' => $this->cuit,
            'category' => $this->category,
            'size' => $this->size,
            'sector' => $this->sector,
            'status' => $this->status,
        ];
    }
}
