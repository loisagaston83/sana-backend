<?php

namespace App\Exceptions\Logistica;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Excepción de dominio de la máquina de estados de Route (ADR-0023) y de su guarda
 * de publicación. Auto-renderiza al envelope { code, message } con el status del
 * contrato (igual criterio que las excepciones de auth en bootstrap/app.php, pero
 * resuelto en la propia excepción para no inflar el handler global).
 */
class RouteTransitionException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 422,
    ) {
        parent::__construct($message);
    }

    public function render($request): JsonResponse
    {
        return response()->json(['code' => $this->errorCode, 'message' => $this->getMessage()], $this->status);
    }

    public static function invalidState(string $current): self
    {
        return new self('route.invalid_state', "La ruta no admite esta transición desde el estado '{$current}'.", 409);
    }

    public static function locked(): self
    {
        return new self('route.locked', 'La ruta ya no está en borrador y no puede editarse.', 422);
    }

    public static function noStops(): self
    {
        return new self('route.no_stops', 'La ruta no tiene paradas.', 422);
    }

    public static function missingAssignment(): self
    {
        return new self('route.missing_assignment', 'La ruta no tiene chofer o vehículo asignado.', 422);
    }

    public static function caaExpired(string $detail): self
    {
        return new self('route.caa_expired', "No se puede publicar: CAA vencido ({$detail}).", 422);
    }

    public static function incompatibleResidue(): self
    {
        return new self('route.incompatible_residue', 'El vehículo transporta tipos de residuo que la planta destino no puede tratar.', 422);
    }
}
