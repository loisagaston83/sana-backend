<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de DETALLE de Chofer (show/store/update). A diferencia de DriverResource
 * (index liviano, 7 claves), expone TODOS los campos: contacto, capacitacion en
 * peligrosos, preferencias operativas, dias libres y timestamps. Incluye user_uuid
 * (la persona vinculada, identidad global) para que el front pueda enlazarla.
 *
 * Fechas date-only (license/hazardous) -> 'Y-m-d'; timestamps -> ISO 8601.
 */
class DriverDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'user_uuid' => $this->user?->uuid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'dni' => $this->dni,
            'phone' => $this->phone,
            'license_number' => $this->license_number,
            'license_class' => $this->license_class,
            'license_expires_at' => $this->license_expires_at?->toDateString(),
            'hazardous_training_cert' => $this->hazardous_training_cert,
            'hazardous_training_expires_at' => $this->hazardous_training_expires_at?->toDateString(),
            'preferred_zone' => $this->preferred_zone,
            'weekly_days_off' => $this->weekly_days_off,
            'status' => $this->status,
            'notes' => $this->notes,
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
