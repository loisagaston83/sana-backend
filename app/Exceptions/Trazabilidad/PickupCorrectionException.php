<?php

namespace App\Exceptions\Trazabilidad;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Excepción de dominio de las correcciones post-firma (SANA-4, F4). Auto-renderiza al
 * envelope { code, message } con el status del contrato correcciones.md.
 */
class PickupCorrectionException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 409,
    ) {
        parent::__construct($message);
    }

    public function render($request): JsonResponse
    {
        return response()->json(['code' => $this->errorCode, 'message' => $this->getMessage()], $this->status);
    }

    /** El aprobador no puede ser el mismo que registró la corrección (segregación de funciones). */
    public static function sameUser(): self
    {
        return new self('correction.same_user', 'La corrección debe aprobarla un Administrativo distinto del que la registró.', 409);
    }

    /** Solo se puede decidir una corrección en estado pending. */
    public static function invalidState(): self
    {
        return new self('correction.invalid_state', 'La corrección no está pendiente de aprobación.', 409);
    }
}
