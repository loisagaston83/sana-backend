<?php

namespace App\Http\Controllers\Api\Drivers;

use App\Http\Controllers\Controller;
use App\Http\Requests\Drivers\StoreDriverRequest;
use App\Http\Requests\Drivers\UpdateDriverRequest;
use App\Http\Resources\DriverDetailResource;
use App\Http\Resources\DriverResource;
use App\Services\Drivers\DriverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Choferes del operador activo (U-1a). Controller delgado: delega la query en
 * DriverService y devuelve el Resource. La autorizacion por permiso (driver.view)
 * la hace el middleware can: de la ruta, no este controller.
 *
 * No necesita resolver/rehidratar el Operator: el scoping por operador lo aplica el
 * global scope de BelongsToOperator dentro del service, sobre el operador bindeado
 * por resolve.operator.
 */
class DriversController extends Controller
{
    public function __construct(
        private readonly DriverService $drivers,
    ) {}

    /**
     * GET /api/v1/drivers — choferes del operador activo, ordenados por last_name,
     * en DriverResource plano (7 claves).
     */
    public function index(): AnonymousResourceCollection
    {
        return DriverResource::collection(
            $this->drivers->listForActiveOperator()
        );
    }

    /**
     * GET /api/v1/drivers/{uuid} — detalle de un chofer del operador activo (404 si
     * el uuid no existe o es de otro operador).
     */
    public function show(string $uuid): DriverDetailResource
    {
        return new DriverDetailResource(
            $this->drivers->findForActiveOperator($uuid)
        );
    }

    /**
     * POST /api/v1/drivers — alta de chofer en el operador activo (201). user_uuid
     * (persona) lo valida el request y lo mapea el service.
     */
    public function store(StoreDriverRequest $request): JsonResponse
    {
        $driver = $this->drivers->create($request->validated());

        return DriverDetailResource::make($driver)
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PUT|PATCH /api/v1/drivers/{uuid} — edicion de un chofer del operador activo.
     */
    public function update(UpdateDriverRequest $request, string $uuid): DriverDetailResource
    {
        return new DriverDetailResource(
            $this->drivers->update($uuid, $request->validated())
        );
    }
}
