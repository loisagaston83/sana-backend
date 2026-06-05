<?php

namespace App\Http\Controllers\Api\Trazabilidad;

use App\Http\Controllers\Controller;
use App\Http\Requests\Trazabilidad\StoreAttachmentRequest;
use App\Http\Resources\Trazabilidad\PickupAttachmentResource;
use App\Services\Trazabilidad\PickupAttachmentService;
use Illuminate\Http\JsonResponse;

/**
 * Fotos del retiro (SANA-4, F2). Controller delgado: delega en
 * PickupAttachmentService. authZ via can:pickup.complete; el global scope aísla por
 * operador. Idempotente por uuid del attachment (201 crea / 200 ya existía).
 */
class PickupAttachmentController extends Controller
{
    public function __construct(
        private readonly PickupAttachmentService $attachments,
    ) {}

    public function store(StoreAttachmentRequest $request, string $uuid): JsonResponse
    {
        [$attachment, $created] = $this->attachments->store(
            $uuid,
            $request->validated(),
            $request->file('file'),
            $request->user(),
        );

        return PickupAttachmentResource::make($attachment)
            ->response()
            ->setStatusCode($created ? 201 : 200);
    }
}
