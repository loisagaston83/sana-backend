<?php

namespace App\Http\Resources\Trazabilidad;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de PickupCorrection (F4). Forma del contrato correcciones.md (create +
 * approve). `pdf_url` aparece recién cuando el job genera el PDF hijo.
 */
class PickupCorrectionResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'status' => $this->status,
            'field_corrected' => $this->field_corrected,
            'old_value' => $this->old_value,
            'new_value' => $this->new_value,
            'approved_at' => $this->approved_at?->toIso8601String(),
            'pdf_url' => $this->pdf_url,
        ];
    }
}
