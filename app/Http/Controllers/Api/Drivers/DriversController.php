<?php

namespace App\Http\Controllers\Api\Drivers;

use App\Http\Controllers\Controller;
use App\Http\Resources\DriverResource;
use App\Services\Drivers\DriverService;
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
}
