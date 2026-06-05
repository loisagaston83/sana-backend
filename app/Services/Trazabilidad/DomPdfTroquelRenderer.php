<?php

namespace App\Services\Trazabilidad;

use App\Models\Pickup;
use Barryvdh\DomPDF\Facade\Pdf;

/**
 * Implementación de producción de TroquelRenderer con barryvdh/laravel-dompdf
 * (ADR-0027). Renderiza la plantilla Blade `trazabilidad.troquel` a HTML y la
 * convierte a PDF en PHP puro (sin Chromium/Node).
 *
 * NOTA: requiere `composer require barryvdh/laravel-dompdf` (T001). El binding por
 * default apunta acá; en tests se bindea un fake, por lo que esta clase no se
 * autocarga si el paquete aún no está instalado.
 */
class DomPdfTroquelRenderer implements TroquelRenderer
{
    public function render(Pickup $pickup): string
    {
        $pickup->loadMissing(['sucursal.generator', 'responsible', 'items.residueType', 'route']);

        return Pdf::loadView('trazabilidad.troquel', ['pickup' => $pickup])
            ->setPaper('a4')
            ->output();
    }
}
