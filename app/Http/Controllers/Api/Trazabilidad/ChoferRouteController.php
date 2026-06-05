<?php

namespace App\Http\Controllers\Api\Trazabilidad;

use App\Http\Controllers\Controller;
use App\Http\Resources\Trazabilidad\ChoferRouteResource;
use App\Services\Trazabilidad\ChoferRouteService;
use Illuminate\Http\Request;

/**
 * Ruta del día del Recolector (SANA-4, F1). Controller delgado: delega en
 * ChoferRouteService. La autorización por permiso (route.view_own) la hace el
 * middleware can: de la ruta; el aislamiento multi-tenant lo da el global scope.
 */
class ChoferRouteController extends Controller
{
    public function __construct(
        private readonly ChoferRouteService $choferRoutes,
    ) {}

    public function routeToday(Request $request): ChoferRouteResource
    {
        return new ChoferRouteResource(
            $this->choferRoutes->routeToday($request->user(), $request->query('date'))
        );
    }
}
