<?php

namespace App\Http\Controllers\Api\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\PutRouteTemplateStopsRequest;
use App\Http\Requests\Logistica\StoreRouteTemplateRequest;
use App\Http\Requests\Logistica\UpdateRouteTemplateRequest;
use App\Http\Resources\RouteTemplateDetailResource;
use App\Http\Resources\RouteTemplateResource;
use App\Services\Logistica\RouteTemplateService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Plantillas recurrentes de ruta del operador activo (SANA-3, US2). Controller
 * delgado: delega en RouteTemplateService. La materialización a rutas concretas la
 * hace el comando routes:materialize, no un endpoint (ADR-0024).
 */
class RouteTemplatesController extends Controller
{
    public function __construct(
        private readonly RouteTemplateService $templates,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        $active = $request->has('active') ? $request->boolean('active') : null;

        return RouteTemplateResource::collection(
            $this->templates->listForActiveOperator($active)
        );
    }

    public function show(string $uuid): RouteTemplateDetailResource
    {
        return new RouteTemplateDetailResource(
            $this->templates->findForActiveOperator($uuid)
        );
    }

    public function store(StoreRouteTemplateRequest $request): JsonResponse
    {
        $template = $this->templates->create($request->validated());

        return RouteTemplateDetailResource::make($template)
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdateRouteTemplateRequest $request, string $uuid): RouteTemplateDetailResource
    {
        return new RouteTemplateDetailResource(
            $this->templates->update($uuid, $request->validated())
        );
    }

    public function destroy(string $uuid): JsonResponse
    {
        $this->templates->delete($uuid);

        return response()->json(['message' => 'Plantilla eliminada.']);
    }

    public function updateStops(PutRouteTemplateStopsRequest $request, string $uuid): RouteTemplateDetailResource
    {
        return new RouteTemplateDetailResource(
            $this->templates->syncStops($uuid, $request->validated()['stops'])
        );
    }
}
