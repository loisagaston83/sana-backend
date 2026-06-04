<?php

namespace App\Exceptions\Logistica;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Estado inválido en el ciclo de vida de una PickupRequest (pending → assigned →
 * cancelled). Auto-renderiza a { code, message } con 409.
 */
class PickupRequestTransitionException extends RuntimeException
{
    public function __construct(string $message)
    {
        parent::__construct($message);
    }

    public function render($request): JsonResponse
    {
        return response()->json(['code' => 'pickup_request.invalid_state', 'message' => $this->getMessage()], 409);
    }

    public static function fromState(string $current): self
    {
        return new self("La solicitud no admite esta acción desde el estado '{$current}'.");
    }
}
