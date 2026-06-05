<?php

namespace App\Http\Controllers\Api\Planta;

use App\Http\Controllers\Controller;
use App\Http\Requests\Planta\OpenReceptionRequest;
use App\Http\Requests\Planta\ReconcileReceptionRequest;
use App\Http\Resources\Planta\PendingReceptionPickupResource;
use App\Http\Resources\Planta\ReceptionResource;
use App\Services\Planta\ReceptionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Recepción en planta (SANA-5). Controller delgado: delega en ReceptionService. authZ por
 * permiso via can:reception.create / reception.reconcile (en la ruta). Las reglas de negocio
 * (Pickup completado, una recepción por Pickup, umbrales de discrepancia) viven en el service.
 */
class ReceptionsController extends Controller
{
    public function __construct(
        private readonly ReceptionService $receptions,
    ) {}

    public function index(): AnonymousResourceCollection
    {
        return ReceptionResource::collection($this->receptions->listForActiveOperator());
    }

    public function show(string $uuid): ReceptionResource
    {
        return new ReceptionResource($this->receptions->find($uuid));
    }

    public function pendingPickups(): AnonymousResourceCollection
    {
        return PendingReceptionPickupResource::collection($this->receptions->pendingPickups());
    }

    public function store(OpenReceptionRequest $request): JsonResponse
    {
        [$reception, $created] = $this->receptions->open($request->validated());

        return ReceptionResource::make($reception->load(['pickup.sucursal', 'plant']))
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }

    public function reconcile(ReconcileReceptionRequest $request, string $uuid): ReceptionResource
    {
        $reception = $this->receptions->reconcile($uuid, $request->validated(), $request->user());

        return new ReceptionResource($reception->load(['pickup.sucursal', 'plant', 'receivedBy']));
    }
}
