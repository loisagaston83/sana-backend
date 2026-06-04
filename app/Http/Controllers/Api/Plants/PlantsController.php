<?php

namespace App\Http\Controllers\Api\Plants;

use App\Http\Controllers\Controller;
use App\Http\Resources\PlantResource;
use App\Services\Plants\PlantService;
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
}
