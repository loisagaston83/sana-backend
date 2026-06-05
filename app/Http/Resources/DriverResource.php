<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource liviano y plano para el index de choferes (U-1a, operador activo).
 * Expone uuid (id de API, ADR-0007) + nombre, dni, clase de licencia, su
 * vencimiento y estado. NO incluye license_number/phone/hazardous/weekly_days_off/
 * notes ni el user vinculado — eso es del detalle, no del index.
 *
 * license_expires_at se serializa como fecha 'Y-m-d' (toDateString), no el ISO
 * completo del cast 'date' — es un dato date-only regulatorio.
 */
class DriverResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'first_name' => $this->first_name,
            'last_name' => $this->last_name,
            'dni' => $this->dni,
            // email de la persona vinculada (User): lo usa el selector de chofer en el
            // alta de rutas. Se eager-loadea en DriverService para evitar N+1.
            'email' => $this->user?->email,
            'license_class' => $this->license_class,
            'license_expires_at' => $this->license_expires_at?->toDateString(),
            'status' => $this->status,
        ];
    }
}
