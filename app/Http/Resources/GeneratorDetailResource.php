<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de DETALLE de Generador (show/store/update). A diferencia de
 * GeneratorResource (index liviano, 7 claves), expone TODOS los campos de dominio:
 * habilitaciones, CAA, estado + auditoria de estado, notas y timestamps. Pensado
 * para la vista de detalle/edicion del front.
 *
 * Fechas date-only (caa_*) -> 'Y-m-d'; status_changed_at + timestamps -> ISO 8601.
 */
class GeneratorDetailResource extends JsonResource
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
            'opds_registration' => $this->opds_registration,
            'municipal_license' => $this->municipal_license,
            'sisa_code' => $this->sisa_code,
            'caa_number' => $this->caa_number,
            'caa_issued_at' => $this->caa_issued_at?->toDateString(),
            'caa_expires_at' => $this->caa_expires_at?->toDateString(),
            'status' => $this->status,
            'status_changed_at' => $this->status_changed_at?->toIso8601String(),
            'status_reason' => $this->status_reason,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
