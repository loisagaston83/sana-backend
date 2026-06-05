<?php

namespace App\Exceptions\Planta;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Excepción de dominio de la recepción en planta (SANA-5). Auto-renderiza al envelope
 * { code, message } con el status correspondiente (mismo patrón que PickupSyncException).
 */
class ReceptionException extends RuntimeException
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

    /** Solo se reciben Pickups completados (con troquel emitido). */
    public static function pickupNotCompleted(): self
    {
        return new self('reception.pickup_not_completed', 'Solo se pueden recibir recolecciones completadas.', 422);
    }

    /** La recepción ya fue pesada/reconciliada: en el MVP no se re-pesa. */
    public static function alreadyReconciled(): self
    {
        return new self('reception.already_reconciled', 'Esta recepción ya fue reconciliada.', 409);
    }

    /** Discrepancia mayor al umbral de confirmación (>15%) sin nota del operario. */
    public static function notesRequired(): self
    {
        return new self(
            'reception.notes_required',
            'La discrepancia supera el umbral: registrá una nota para confirmar la recepción.',
            422,
        );
    }
}
