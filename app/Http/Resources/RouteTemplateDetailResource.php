<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de DETALLE de RouteTemplate (show/store/update). Incluye las paradas en
 * orden con datos de la sucursal.
 */
class RouteTemplateDetailResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'uuid' => $this->uuid,
            'name' => $this->name,
            'plant' => $this->plant ? ['uuid' => $this->plant->uuid, 'name' => $this->plant->name] : null,
            'recurrence' => $this->recurrence,
            'active' => $this->active,
            'stops' => $this->stops->map(fn ($stop) => [
                'uuid' => $stop->uuid,
                'sequence_order' => $stop->sequence_order,
                'estimated_duration_min' => $stop->estimated_duration_min,
                'sucursal' => $stop->sucursal ? [
                    'uuid' => $stop->sucursal->uuid,
                    'alias' => $stop->sucursal->alias,
                ] : null,
            ])->all(),
            'created_at' => $this->created_at?->toIso8601String(),
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
