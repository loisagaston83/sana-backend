<?php

namespace App\Http\Controllers\Api\Generators;

use App\Http\Controllers\Controller;
use App\Http\Resources\SucursalDetailResource;
use App\Http\Resources\SucursalResource;
use App\Services\Generators\SucursalService;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Sucursales del operador activo (parte del agregado Generator). Controller delgado:
 * delega en SucursalService. AuthZ por permiso (generator.view) en la ruta.
 *
 * Lectura solamente por ahora (listado anidado + detalle): es el prerequisito del
 * selector de paradas del front de rutas (SANA-3). El create/update/delete queda como
 * follow-up, siguiendo la cadencia del repo (index primero, escritura después).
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
}
