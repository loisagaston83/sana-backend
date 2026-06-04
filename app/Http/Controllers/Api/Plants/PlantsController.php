<?php

namespace App\Http\Controllers\Api\Plants;

use App\Http\Controllers\Controller;
use App\Http\Requests\Plants\StorePlantRequest;
use App\Http\Requests\Plants\UpdatePlantRequest;
use App\Http\Resources\PlantDetailResource;
use App\Http\Resources\PlantResource;
use App\Services\Plants\PlantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Plantas de tratamiento del operador activo (U-1a). Controller delgado: delega la
 * query en PlantService y devuelve el Resource. La autorizacion por permiso
 * (plant.view) la hace el middleware can: de la ruta, no este controller.
 *
 * No necesita resolver/rehidratar el Operator: el scoping por operador lo aplica el
 * global scope de BelongsToOperator dentro del service, sobre el operador bindeado
 * por resolve.operator.
 */
class PlantsController extends Controller
{
    public function __construct(
        private readonly PlantService $plants,
    ) {}

    /**
     * GET /api/v1/plants — plantas del operador activo, ordenadas por name, en
     * PlantResource plano (5 claves).
     */
    public function index(): AnonymousResourceCollection
    {
        return PlantResource::collection(
            $this->plants->listForActiveOperator()
        );
    }

    /**
     * GET /api/v1/plants/{uuid} — detalle de una planta del operador activo (404 si
     * el uuid no existe o es de otro operador).
     */
    public function show(string $uuid): PlantDetailResource
    {
        return new PlantDetailResource(
            $this->plants->findForActiveOperator($uuid)
        );
    }

    /**
     * POST /api/v1/plants — alta de planta en el operador activo (201).
     */
    public function store(StorePlantRequest $request): JsonResponse
    {
        $plant = $this->plants->create($request->validated());

        return PlantDetailResource::make($plant)
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PUT|PATCH /api/v1/plants/{uuid} — edicion de una planta del operador activo.
     */
    public function update(UpdatePlantRequest $request, string $uuid): PlantDetailResource
    {
        return new PlantDetailResource(
            $this->plants->update($uuid, $request->validated())
        );
    }
}
