<?php

namespace App\Http\Resources\Trazabilidad;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de PickupAttachment (foto del retiro). Forma del contrato pickups-sync.md.
 */
class PickupAttachmentResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'type' => $this->type,
            'file_path' => $this->file_path,
            'uploaded_at' => $this->uploaded_at?->toIso8601String(),
        ];
    }
}
