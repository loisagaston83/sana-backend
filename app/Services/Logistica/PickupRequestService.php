<?php

namespace App\Services\Logistica;

use App\Exceptions\Logistica\PickupRequestTransitionException;
use App\Models\GeneratorSucursal;
use App\Models\PickupRequest;
use App\Models\Route;
use Illuminate\Database\Eloquent\Collection;

/**
 * Capa de dominio de las solicitudes de recolección bajo demanda (Logística, US4).
 * Scoping por operador vía global scope. `status` y `assigned_route_id` NO son
 * fillable: cambian sólo por assign()/cancel().
 */
class PickupRequestService
{
    /**
     * @return Collection<int, PickupRequest>
     */
    public function listForActiveOperator(?string $status = null): Collection
    {
        return PickupRequest::query()
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            ->with(['sucursal', 'assignedRoute'])
            ->orderByDesc('created_at')
            ->get();
    }

    public function findForActiveOperator(string $uuid): PickupRequest
    {
        return PickupRequest::where('uuid', $uuid)
            ->with(['sucursal', 'assignedRoute'])
            ->firstOrFail();
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): PickupRequest
    {
        $request = PickupRequest::create([
            'sucursal_id' => GeneratorSucursal::where('uuid', $data['sucursal_uuid'])->firstOrFail()->id,
            'urgency' => $data['urgency'] ?? 'normal',
            'preferred_window' => $data['preferred_window'] ?? null,
            'notes' => $data['notes'] ?? null,
        ]);

        return $this->findForActiveOperator($request->uuid);
    }

    public function assign(string $uuid, string $routeUuid): PickupRequest
    {
        $request = $this->findForActiveOperator($uuid);

        if ($request->status !== PickupRequest::STATUS_PENDING) {
            throw PickupRequestTransitionException::fromState($request->status);
        }

        $routeId = Route::where('uuid', $routeUuid)->firstOrFail()->id;
        $request->forceFill([
            'status' => PickupRequest::STATUS_ASSIGNED,
            'assigned_route_id' => $routeId,
        ])->save();

        return $this->findForActiveOperator($uuid);
    }

    public function cancel(string $uuid): PickupRequest
    {
        $request = $this->findForActiveOperator($uuid);

        if ($request->status === PickupRequest::STATUS_CANCELLED) {
            throw PickupRequestTransitionException::fromState($request->status);
        }

        $request->forceFill(['status' => PickupRequest::STATUS_CANCELLED])->save();

        return $this->findForActiveOperator($uuid);
    }
}
