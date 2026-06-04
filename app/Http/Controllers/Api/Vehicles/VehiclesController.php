<?php

namespace App\Http\Controllers\Api\Vehicles;

use App\Http\Controllers\Controller;
use App\Http\Requests\Vehicles\StoreVehicleRequest;
use App\Http\Requests\Vehicles\UpdateVehicleRequest;
use App\Http\Resources\VehicleDetailResource;
use App\Http\Resources\VehicleResource;
use App\Services\Vehicles\VehicleService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Vehiculos del operador activo (U-1a). Controller delgado: delega la query en
 * VehicleService y devuelve el Resource. La autorizacion por permiso (vehicle.view)
 * la hace el middleware can: de la ruta, no este controller.
 *
 * No necesita resolver/rehidratar el Operator: el scoping por operador lo aplica el
 * global scope de BelongsToOperator dentro del service, sobre el operador bindeado
 * por resolve.operator.
 */
class VehiclesController extends Controller
{
    public function __construct(
        private readonly VehicleService $vehicles,
    ) {}

    /**
     * GET /api/v1/vehicles — vehiculos del operador activo, ordenados por plate, en
     * VehicleResource plano (8 claves).
     */
    public function index(): AnonymousResourceCollection
    {
        return VehicleResource::collection(
            $this->vehicles->listForActiveOperator()
        );
    }

    /**
     * GET /api/v1/vehicles/{uuid} — detalle de un vehiculo del operador activo (404
     * si el uuid no existe o es de otro operador).
     */
    public function show(string $uuid): VehicleDetailResource
    {
        return new VehicleDetailResource(
            $this->vehicles->findForActiveOperator($uuid)
        );
    }

    /**
     * POST /api/v1/vehicles — alta de vehiculo en el operador activo (201).
     */
    public function store(StoreVehicleRequest $request): JsonResponse
    {
        $vehicle = $this->vehicles->create($request->validated());

        return VehicleDetailResource::make($vehicle)
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PUT|PATCH /api/v1/vehicles/{uuid} — edicion de un vehiculo del operador activo.
     */
    public function update(UpdateVehicleRequest $request, string $uuid): VehicleDetailResource
    {
        return new VehicleDetailResource(
            $this->vehicles->update($uuid, $request->validated())
        );
    }
}
