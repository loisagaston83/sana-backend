<?php

namespace App\Services\Trazabilidad;

use App\Exceptions\Trazabilidad\ChoferRouteException;
use App\Models\Driver;
use App\Models\PickupTag;
use App\Models\ResidueType;
use App\Models\Route;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * ChoferRouteService (SANA-4 / F1) — arma el payload de inicio de turno del
 * Recolector: la ruta publicada del día del chofer autenticado + los maestros que la
 * PWA necesita para operar offline (tipos esperados por sucursal, responsables
 * habilitados, etiquetas del talonario asignadas, catálogo de tipos).
 *
 * Multi-tenant: todas las consultas pasan por el global scope BelongsToOperator
 * (operador activo bindeado por el middleware), así el chofer NUNCA ve rutas de otro
 * operador. `route.view_own` se valida en la ruta (middleware can:).
 */
class ChoferRouteService
{
    /**
     * @return array{route: Route, pickup_tags: Collection, residue_types: Collection}
     *
     * @throws ChoferRouteException si el usuario no es chofer del operador activo o no
     *                              tiene ruta publicada/en curso para la fecha.
     */
    public function routeToday(User $user, ?string $date = null): array
    {
        $day = $date !== null ? Carbon::parse($date)->toDateString() : Carbon::now()->toDateString();

        // 1:1 por operador (ADR-0014): el global scope filtra por el operador activo.
        $driver = Driver::where('user_id', $user->id)->first();

        if ($driver === null) {
            // El usuario no es chofer en este operador → no hay ruta que mostrar.
            throw ChoferRouteException::noneToday();
        }

        $route = Route::query()
            ->where('driver_id', $driver->id)
            ->whereDate('scheduled_at', $day)
            ->whereIn('status', [Route::STATUS_PUBLISHED, Route::STATUS_IN_PROGRESS])
            ->with([
                'plant',
                'vehicle',
                'stops.sucursal.residueTypes',
                'stops.sucursal.activeResponsibles',
            ])
            ->first();

        if ($route === null) {
            throw ChoferRouteException::noneToday();
        }

        // Etiquetas del talonario asignadas al chofer (online; se descargan al turno).
        $pickupTags = PickupTag::where('assigned_to_driver_id', $driver->id)
            ->where('status', PickupTag::STATUS_ASSIGNED)
            ->get();

        // Catálogo global de tipos de residuo activos (sin operator_id).
        $residueTypes = ResidueType::where('active', true)->get();

        return [
            'route' => $route,
            'pickup_tags' => $pickupTags,
            'residue_types' => $residueTypes,
        ];
    }
}
