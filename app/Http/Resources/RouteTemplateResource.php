<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource liviano para el index de plantillas de ruta (operador activo).
 */
class RouteTemplateResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'plant' => $this->plant ? ['uuid' => $this->plant->uuid, 'name' => $this->plant->name] : null,
            'recurrence' => $this->recurrence,
            'active' => $this->active,
            'stops_count' => $this->stops_count ?? $this->stops()->count(),
        ];
    }
}
