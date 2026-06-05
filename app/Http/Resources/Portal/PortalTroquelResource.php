<?php

namespace App\Http\Resources\Portal;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Troquel/recolección como lo ve el Generador en su portal (SANA-9). Envuelve un Pickup
 * completado (con `sucursal` e `items` cargados). `troquel_available` habilita la descarga
 * del PDF; queda false mientras el job F5 todavía no lo emitió.
 */
class PortalTroquelResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'pickup_uuid' => $this->uuid,
            'code' => $this->code,
            'completed_at' => $this->completed_at?->toIso8601String(),
            'sucursal' => $this->sucursal ? ['uuid' => $this->sucursal->uuid, 'alias' => $this->sucursal->alias] : null,
            'declared_weight_kg' => (float) $this->items->sum('declared_weight_kg'),
            'troquel_available' => $this->troquel_pdf_url !== null,
        ];
    }
}
