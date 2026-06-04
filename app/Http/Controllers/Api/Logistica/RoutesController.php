<?php

namespace App\Http\Controllers\Api\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\StoreRouteRequest;
use App\Http\Requests\Logistica\UpdateRouteRequest;
use App\Http\Resources\RouteDetailResource;
use App\Http\Resources\RouteResource;
use App\Services\Logistica\RouteService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Rutas del operador activo (SANA-3). Controller delgado: delega en RouteService. La
 * autorización por permiso (route.*) la hace el middleware can: de la ruta. Las
 * transiciones de estado son endpoints de acción dedicados (ADR-0023), no PATCH de
 * status.
 */
class RoutesController extends Controller
{
    public function __construct(
        private readonly RouteService $routes,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return RouteResource::collection(
            $this->routes->listForActiveOperator($request->query('status'))
        );
    }

    public function show(string $uuid): RouteDetailResource
    {
        return new RouteDetailResource(
            $this->routes->findForActiveOperator($uuid)
        );
    }

    public function store(StoreRouteRequest $request): JsonResponse
    {
        $route = $this->routes->create($request->validated());

        return RouteDetailResource::make($route)
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateRouteRequest $request, string $uuid): RouteDetailResource
    {
        return new RouteDetailResource(
            $this->routes->update($uuid, $request->validated())
        );
    }

    public function destroy(string $uuid): JsonResponse
    {
        $this->routes->delete($uuid);

        return response()->json(['message' => 'Ruta eliminada.']);
    }

    public function publish(string $uuid): RouteDetailResource
    {
        return new RouteDetailResource(
            $this->routes->publish($uuid)
        );
    }

    public function close(string $uuid): RouteDetailResource
    {
        return new RouteDetailResource(
            $this->routes->close($uuid)
        );
    }
}
