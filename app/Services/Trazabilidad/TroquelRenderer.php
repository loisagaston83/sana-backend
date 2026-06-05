<?php

namespace App\Services\Trazabilidad;

use App\Models\Pickup;

/**
 * Renderiza el PDF del troquel a bytes. La implementación de producción usa DomPDF
 * (ADR-0027); abstraerla detrás de esta interfaz permite (a) inyectar un fake en
 * tests sin depender del binario de PDF y (b) cambiar de motor con un solo binding si
 * un futuro ADR lo supersede.
 */
interface TroquelRenderer
{
    /** Devuelve los bytes del PDF del troquel para un Pickup ya completado y codificado. */
    public function render(Pickup $pickup): string;
}
