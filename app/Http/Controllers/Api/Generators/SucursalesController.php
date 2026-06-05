<?php

namespace App\Http\Controllers\Api\Generators;

use App\Http\Controllers\Controller;
use App\Http\Requests\Generators\StoreSucursalRequest;
use App\Http\Requests\Generators\UpdateSucursalRequest;
use App\Http\Resources\SucursalDetailResource;
use App\Http\Resources\SucursalResource;
use App\Services\Generators\SucursalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Sucursales del operador activo (parte del agregado Generator). Controller delgado:
 * delega en SucursalService. AuthZ por permiso en la ruta (generator.view para leer,
 * generator.update para alta/edición, generator.delete para baja).
 */
class SucursalesController extends Controller
{
    public function __construct(
        private readonly SucursalService $sucursales,
    ) {}

    /**
     * GET /api/v1/generators/{uuid}/sucursales — sucursales de un generador del
     * operador activo (404 si el generador no existe o es de otro operador).
     */
    public function index(string $generatorUuid): AnonymousResourceCollection
    {
        return SucursalResource::collection(
            $this->sucursales->listForGenerator($generatorUuid)
        );
    }

    /**
     * GET /api/v1/sucursales/{uuid} — detalle de una sucursal del operador activo.
     */
    public function show(string $uuid): SucursalDetailResource
    {
        return new SucursalDetailResource(
            $this->sucursales->findForActiveOperator($uuid)
        );
    }

    /**
     * POST /api/v1/generators/{uuid}/sucursales — alta de sucursal bajo el generador
     * (404 si el generador no existe o es de otro operador).
     */
    public function store(StoreSucursalRequest $request, string $generatorUuid): JsonResponse
    {
        $sucursal = $this->sucursales->createForGenerator($generatorUuid, $request->validated());

        return SucursalDetailResource::make($sucursal)
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PUT|PATCH /api/v1/sucursales/{uuid} — edición de una sucursal del operador activo.
     */
    public function update(UpdateSucursalRequest $request, string $uuid): SucursalDetailResource
    {
        return new SucursalDetailResource(
            $this->sucursales->update($uuid, $request->validated())
        );
    }

    /**
     * DELETE /api/v1/sucursales/{uuid} — baja lógica de la sucursal.
     */
    public function destroy(string $uuid): JsonResponse
    {
        $this->sucursales->delete($uuid);

        return response()->json(['message' => 'Sucursal eliminada.']);
    }
}
