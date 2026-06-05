<?php

namespace App\Http\Controllers\Api\Trazabilidad;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trazabilidad\CreateCorrectionRequest;
use App\Http\Requests\Trazabilidad\DecideCorrectionRequest;
use App\Http\Resources\Trazabilidad\PickupCorrectionResource;
use App\Services\Trazabilidad\PickupCorrectionService;
use Illuminate\Http\JsonResponse;

/**
 * Correcciones post-firma (SANA-4, F4). Controller delgado: delega en
 * PickupCorrectionService. authZ via can:pickup_correction.create / .approve; la
 * segregación (aprobador ≠ solicitante) y el estado pending los valida el service.
 */
class PickupCorrectionController extends Controller
{
    public function __construct(
        private readonly PickupCorrectionService $corrections,
    ) {}

    public function store(CreateCorrectionRequest $request, string $uuid): JsonResponse
    {
        $correction = $this->corrections->create($uuid, $request->validated(), $request->user());

        return PickupCorrectionResource::make($correction)
            ->response()
            ->setStatusCode(201);
    }

    public function decide(DecideCorrectionRequest $request, string $uuid): PickupCorrectionResource
    {
        return new PickupCorrectionResource(
            $this->corrections->decide($uuid, $request->validated()['decision'], $request->user())
        );
    }
}
