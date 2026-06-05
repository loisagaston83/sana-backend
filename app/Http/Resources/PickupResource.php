<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de Pickup (sync / cancel). `code` y `troquel_pdf_url` son null hasta que el
 * GenerateTroquelJob los asigna tras el sync (F5). lat/long son string decimal (la
 * columna no se castea).
 */
class PickupResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'status' => $this->status,
            'code' => $this->code,
            'troquel_pdf_url' => $this->troquel_pdf_url,
            'arrived_at' => $this->arrived_at?->toIso8601String(),
            'completed_at' => $this->completed_at?->toIso8601String(),
            'cancellation_reason' => $this->cancellation_reason,
            'items' => $this->whenLoaded('items', fn () => $this->items->map(fn ($item) => [
                'uuid' => $item->uuid,
                'residue_type_id' => $item->residue_type_id,
                'bag_count' => $item->bag_count,
                'declared_weight_kg' => $item->declared_weight_kg,
            ])->values()),
            'created_at' => $this->created_at?->toIso8601String(),
        ];
    }
}
