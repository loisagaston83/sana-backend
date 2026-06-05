<?php

namespace App\Exceptions\Trazabilidad;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Excepción de dominio del sync de pickups (SANA-4, F2/F2b). Auto-renderiza al
 * envelope { code, message } con el status del contrato pickups-sync.md.
 */
class PickupSyncException extends RuntimeException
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

    /** El pickup ya está completado/inmutable y el payload difiere (Art. V). */
    public static function immutable(): self
    {
        return new self('pickup.immutable', 'La recolección ya está completada y es inmutable.', 409);
    }

    /** La etiqueta del talonario ya fue usada (conflicto → marcar para revisión). */
    public static function tagUsed(): self
    {
        return new self('pickup.tag_used', 'La etiqueta del talonario ya fue utilizada.', 422);
    }

    /** Etiqueta inexistente o no asignada al chofer/operador. */
    public static function tagInvalid(): self
    {
        return new self('pickup.tag_invalid', 'La etiqueta del talonario no es válida para este operador.', 422);
    }

    /** CAA vencido (operador o generador) — bloquea la operación. */
    public static function caaExpired(string $detail): self
    {
        return new self('pickup.caa_expired', "No se puede registrar: CAA vencido ({$detail}).", 422);
    }
}
