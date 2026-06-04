<?php

namespace App\Http\Controllers\Api\Generators;

use App\Http\Controllers\Controller;
use App\Http\Requests\Generators\StoreGeneratorRequest;
use App\Http\Requests\Generators\UpdateGeneratorRequest;
use App\Http\Resources\GeneratorDetailResource;
use App\Http\Resources\GeneratorResource;
use App\Services\Generators\GeneratorService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Generadores del operador activo (U-1a). Controller delgado: delega la query en
 * GeneratorService y devuelve el Resource. La autorizacion por permiso
 * (generator.view) la hace el middleware can: de la ruta, no este controller.
 *
 * No necesita resolver/rehidratar el Operator (a diferencia de UsersController):
 * el scoping por operador lo aplica el global scope de BelongsToOperator dentro
 * del service, sobre el operador bindeado por resolve.operator.
 */
class GeneratorsController extends Controller
{
    public function __construct(
        private readonly GeneratorService $generators,
    ) {}

    /**
     * GET /api/v1/generators — generadores del operador activo, ordenados por
     * business_name, en GeneratorResource plano (7 claves).
     */
    public function index(): AnonymousResourceCollection
    {
        return GeneratorResource::collection(
            $this->generators->listForActiveOperator()
        );
    }

    /**
     * GET /api/v1/generators/{uuid} — detalle de un generador del operador activo.
     * 404 si el uuid no existe o es de otro operador (global scope).
     */
    public function show(string $uuid): GeneratorDetailResource
    {
        return new GeneratorDetailResource(
            $this->generators->findForActiveOperator($uuid)
        );
    }

    /**
     * POST /api/v1/generators — alta de generador en el operador activo (201).
     */
    public function store(StoreGeneratorRequest $request): JsonResponse
    {
        $generator = $this->generators->create($request->validated());

        return GeneratorDetailResource::make($generator)
            ->response()
            ->setStatusCode(201);
    }

    /**
     * PUT|PATCH /api/v1/generators/{uuid} — edicion de un generador del operador
     * activo.
     */
    public function update(UpdateGeneratorRequest $request, string $uuid): GeneratorDetailResource
    {
        return new GeneratorDetailResource(
            $this->generators->update($uuid, $request->validated())
        );
    }
}
