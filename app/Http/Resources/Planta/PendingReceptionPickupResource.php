<?php

namespace App\Http\Resources\Planta;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Pickup completado pendiente de recepción (SANA-5). Lo que el Operador necesita para
 * elegir qué recolección recibir: código TRQ, sucursal, peso declarado y fecha. Envuelve
 * un Pickup (con `sucursal` e `items` cargados).
 */
class PendingReceptionPickupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'code' => $this->code,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'declared_weight_kg' => (float) $this->items->sum('declared_weight_kg'),
            'sucursal' => $this->sucursal ? [
                'uuid' => $this->sucursal->uuid,
                'alias' => $this->sucursal->alias,
            ] : null,
        ];
    }
}
