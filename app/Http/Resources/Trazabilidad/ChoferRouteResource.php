<?php

namespace App\Http\Resources\Trazabilidad;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Resource de F1 (GET /me/route-today). Envuelve el payload de inicio de turno:
 * la ruta del día con sus paradas en orden (sucursal + tipos esperados + responsables
 * habilitados), las etiquetas del talonario asignadas y el catálogo de tipos.
 *
 * El resource recibe el array que arma ChoferRouteService (claves route/pickup_tags/
 * residue_types), no un modelo. lat/long de la sucursal son string decimal (la columna
 * no se castea, igual que RouteDetailResource).
 */
class ChoferRouteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $route = $this->resource['route'];

        return [
            'route' => [
                'uuid' => $route->uuid,
                'scheduled_at' => $route->scheduled_at?->toDateString(),
                'status' => $route->status,
                'plant' => $route->plant ? ['uuid' => $route->plant->uuid, 'name' => $route->plant->name] : null,
                'vehicle' => $route->vehicle ? ['uuid' => $route->vehicle->uuid, 'plate' => $route->vehicle->plate] : null,
                'stops' => $route->stops->map(fn ($stop) => [
                    'uuid' => $stop->uuid,
                    'sequence_order' => $stop->sequence_order,
                    'sucursal' => $stop->sucursal ? [
                        'uuid' => $stop->sucursal->uuid,
                        'alias' => $stop->sucursal->alias,
                        'address' => $this->sucursalAddress($stop->sucursal),
                        'latitude' => $stop->sucursal->latitude,
                        'longitude' => $stop->sucursal->longitude,
                        'pickup_window' => $stop->sucursal->pickup_window,
                        'expected_residue_types' => $stop->sucursal->residueTypes->map(fn ($rt) => [
                            'uuid' => $rt->uuid,
                            'code' => $rt->code,
                            'name' => $rt->name,
                        ])->values(),
                        'responsibles' => $stop->sucursal->activeResponsibles->map(fn ($r) => [
                            'uuid' => $r->uuid,
                            'name' => $r->name,
                        ])->values(),
                    ] : null,
                ])->values(),
            ],
            'pickup_tags' => $this->resource['pickup_tags']->map(fn ($tag) => [
                'code' => $tag->code,
                'status' => $tag->status,
            ])->values(),
            'residue_types' => $this->resource['residue_types']->map(fn ($rt) => [
                'uuid' => $rt->uuid,
                'code' => $rt->code,
                'name' => $rt->name,
            ])->values(),
        ];
    }

    /** Dirección legible de la sucursal (calle + número + ciudad). */
    private function sucursalAddress($sucursal): string
    {
        return trim(sprintf(
            '%s %s, %s',
            $sucursal->address_street,
            $sucursal->address_number,
            $sucursal->address_city,
        ));
    }
}
