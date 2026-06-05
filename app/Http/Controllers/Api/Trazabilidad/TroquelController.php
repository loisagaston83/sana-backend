<?php

namespace App\Http\Controllers\Api\Trazabilidad;

use App\Http\Controllers\Controller;
use App\Models\Pickup;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Descarga del troquel (PDF) de un Pickup, para el panel del Administrativo (SANA-4 F5).
 * authZ via can:route.view (quien ve la ruta ve sus troqueles). El Pickup se resuelve bajo
 * el global scope del operador → un Pickup de otro operador da 404. El PDF vive en el disco
 * de archivos (`troquel_pdf_url` = path relativo; S3 en prod, local en dev): se streamea, no
 * se expone la URL del storage.
 */
class TroquelController extends Controller
{
    public function download(string $uuid): StreamedResponse
    {
        $pickup = Pickup::where('uuid', $uuid)->firstOrFail();

        if ($pickup->troquel_pdf_url === null || ! Storage::exists($pickup->troquel_pdf_url)) {
            // Pickup sin troquel emitido todavía (job en cola), cancelado o sin PDF.
            abort(404, 'El troquel todavía no está disponible.');
        }

        return Storage::download($pickup->troquel_pdf_url, ($pickup->code ?? 'troquel').'.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
