<?php

namespace App\Services\Trazabilidad;

use App\Models\PickupCorrection;

/**
 * Renderiza el PDF HIJO de una corrección (encadenado al troquel original) a bytes. Se
 * abstrae igual que TroquelRenderer: impl de producción con DomPDF (ADR-0027), fake en
 * tests.
 */
interface CorrectionPdfRenderer
{
    public function render(PickupCorrection $correction): string;
}
