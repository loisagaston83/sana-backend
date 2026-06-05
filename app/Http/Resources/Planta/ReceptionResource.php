<?php

namespace App\Http\Resources\Planta;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de Reception (SANA-5). `status` derivado: 'open' (abierta, sin pesar) o
 * 'reconciled'. Los pesos viajan como número (float). Embebe el Pickup (uuid + código TRQ
 * + sucursal) y la planta cuando están cargados.
 */
class ReceptionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'status' => $this->isReconciled() ? 'reconciled' : 'open',
            'declared_weight_kg' => (float) $this->declared_weight_kg,
            'received_weight_kg' => $this->received_weight_kg !== null ? (float) $this->received_weight_kg : null,
            'discrepancy_pct' => $this->discrepancy_pct !== null ? (float) $this->discrepancy_pct : null,
            'discrepancy_flagged' => (bool) $this->discrepancy_flagged,
            'discrepancy_notes' => $this->discrepancy_notes,
            'pickup_tag_code' => $this->pickup_tag_code,
            'received_at' => $this->received_at?->toIso8601String(),
            'plant' => $this->whenLoaded('plant', fn () => [
                'uuid' => $this->plant->uuid,
                'name' => $this->plant->name,
            ]),
            'pickup' => $this->whenLoaded('pickup', fn () => [
                'uuid' => $this->pickup->uuid,
                'code' => $this->pickup->code,
                'sucursal' => $this->pickup->relationLoaded('sucursal') && $this->pickup->sucursal ? [
                    'uuid' => $this->pickup->sucursal->uuid,
                    'alias' => $this->pickup->sucursal->alias,
                ] : null,
            ]),
            'received_by' => $this->whenLoaded('receivedBy', fn () => $this->receivedBy ? [
                'name' => $this->receivedBy->name,
            ] : null),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
