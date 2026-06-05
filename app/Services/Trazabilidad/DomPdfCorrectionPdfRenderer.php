<?php

namespace App\Services\Trazabilidad;

use App\Models\PickupCorrection;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Implementación de producción de CorrectionPdfRenderer con DomPDF (ADR-0027). El PDF
 * hijo referencia el troquel original por su código TRQ. En tests se bindea un fake.
 */
class DomPdfCorrectionPdfRenderer implements CorrectionPdfRenderer
{
    public function render(PickupCorrection $correction): string
    {
        $correction->loadMissing(['pickup.sucursal.generator', 'requestedBy', 'approvedBy']);

        return Pdf::loadView('trazabilidad.correccion', ['correction' => $correction])
            ->setPaper('a4')
            ->output();
    }
}
