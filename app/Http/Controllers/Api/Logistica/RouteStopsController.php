<?php

namespace App\Http\Controllers\Api\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\PutRouteStopsRequest;
use App\Http\Resources\RouteDetailResource;
use App\Services\Logistica\RouteService;

/**
 * Paradas de una Route (PUT /api/v1/routes/{uuid}/stops). Sync del set completo,
 * sólo mientras la ruta está en draft (RouteService aplica route.locked si no).
 */
class RouteStopsController extends Controller
{
    public function __construct(
        private readonly RouteService $routes,
    ) {}

    public function update(PutRouteStopsRequest $request, string $uuid): RouteDetailResource
    {
        return new RouteDetailResource(
            $this->routes->syncStops($uuid, $request->validated()['stops'])
        );
    }
}
