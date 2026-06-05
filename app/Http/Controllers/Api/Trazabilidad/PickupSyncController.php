<?php

namespace App\Http\Controllers\Api\Trazabilidad;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trazabilidad\CancelPickupRequest;
use App\Http\Requests\Trazabilidad\SyncPickupRequest;
use App\Http\Resources\PickupResource;
use App\Services\Trazabilidad\PickupSyncService;
use Illuminate\Http\JsonResponse;

/**
 * Sync de pickups del Recolector (SANA-4, F2). Controller delgado: delega en
 * PickupSyncService. authZ via can:pickup.complete; el global scope aísla por operador.
 * Idempotente: 201 si crea, 200 si el uuid ya existía.
 */
class PickupSyncController extends Controller
{
    public function __construct(
        private readonly PickupSyncService $pickups,
    ) {}

    public function store(SyncPickupRequest $request): JsonResponse
    {
        [$pickup, $created] = $this->pickups->sync($request->validated());

        return PickupResource::make($pickup->load('items'))
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }

    public function cancel(CancelPickupRequest $request, string $uuid): JsonResponse
    {
        // El uuid del pickup es autoritativo desde la URL (no del body).
        $data = $request->validated();
        $data['uuid'] = $uuid;

        [$pickup, $created] = $this->pickups->cancel($data);

        return PickupResource::make($pickup)
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }
}
