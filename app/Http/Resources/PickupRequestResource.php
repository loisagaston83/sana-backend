<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de PickupRequest (index/store/assign/cancel). Plano: datos de la solicitud
 * + referencia a la sucursal y a la ruta asignada.
 */
class PickupRequestResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'sucursal' => $this->sucursal ? ['uuid' => $this->sucursal->uuid, 'alias' => $this->sucursal->alias] : null,
            'urgency' => $this->urgency,
            'preferred_window' => $this->preferred_window,
            'notes' => $this->notes,
            'status' => $this->status,
            'assigned_route_uuid' => $this->assignedRoute?->uuid,
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
