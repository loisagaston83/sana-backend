<?php

namespace App\Exceptions\Trazabilidad;

use Illuminate\Http\JsonResponse;
use RuntimeException;

/**
 * Excepción de dominio de la ruta del Recolector (SANA-4, F1). Auto-renderiza al
 * envelope { code, message } con el status del contrato (mismo criterio que
 * RouteTransitionException de SANA-3).
 */
class ChoferRouteException extends RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status = 404,
    ) {
        parent::__construct($message);
    }

    public function render($request): JsonResponse
    {
        return response()->json(['code' => $this->errorCode, 'message' => $this->getMessage()], $this->status);
    }

    /** Sin ruta publicada/asignada al chofer para la fecha (la PWA muestra "no tenés rutas hoy"). */
    public static function noneToday(): self
    {
        return new self('route.none_today', 'No tenés rutas asignadas para hoy.', 404);
    }
}
