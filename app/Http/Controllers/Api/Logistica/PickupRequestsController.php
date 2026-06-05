<?php

namespace App\Http\Controllers\Api\Logistica;

use App\Http\Controllers\Controller;
use App\Http\Requests\Logistica\AssignPickupRequestRequest;
use App\Http\Requests\Logistica\StorePickupRequestRequest;
use App\Http\Requests\Logistica\UpdatePickupRequestRequest;
use App\Http\Resources\PickupRequestResource;
use App\Services\Logistica\PickupRequestService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * Solicitudes de recolección bajo demanda del operador activo (SANA-3, US4).
 */
class PickupRequestsController extends Controller
{
    public function __construct(
        private readonly PickupRequestService $requests,
    ) {}

    public function index(Request $request): AnonymousResourceCollection
    {
        return PickupRequestResource::collection(
            $this->requests->listForActiveOperator($request->query('status'))
        );
    }

    public function store(StorePickupRequestRequest $request): JsonResponse
    {
        $pickupRequest = $this->requests->create($request->validated());

        return PickupRequestResource::make($pickupRequest)
            ->response()
            ->setStatusCode(201);
    }

    public function update(UpdatePickupRequestRequest $request, string $uuid): PickupRequestResource
    {
        return new PickupRequestResource(
            $this->requests->update($uuid, $request->validated())
        );
    }

    public function destroy(string $uuid): JsonResponse
    {
        $this->requests->delete($uuid);

        return response()->json(null, 204);
    }

    public function assign(AssignPickupRequestRequest $request, string $uuid): PickupRequestResource
    {
        return new PickupRequestResource(
            $this->requests->assign($uuid, $request->validated()['route_uuid'])
        );
    }

    public function cancel(string $uuid): PickupRequestResource
    {
        return new PickupRequestResource(
            $this->requests->cancel($uuid)
        );
    }
}
