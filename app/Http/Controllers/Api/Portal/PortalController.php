<?php

namespace App\Http\Controllers\Api\Portal;

use App\Http\Controllers\Controller;
use App\Http\Resources\Portal\PortalTroquelResource;
use App\Services\Portal\PortalService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Portal del Generador (SANA-9). Read-only: el cliente ve y descarga SUS troqueles. authZ
 * via can:troquel.view; el scoping al generador del usuario lo hace el PortalService (no
 * alcanza el del operador: hay otros clientes en el mismo operador).
 */
class PortalController extends Controller
{
    public function __construct(
        private readonly PortalService $portal,
    ) {}

    public function troqueles(Request $request): AnonymousResourceCollection
    {
        return PortalTroquelResource::collection(
            $this->portal->troquelesForUser($request->user())
        );
    }

    public function download(Request $request, string $uuid): StreamedResponse
    {
        $pickup = $this->portal->findTroquelPickupForUser($request->user(), $uuid);

        if ($pickup->troquel_pdf_url === null || ! Storage::exists($pickup->troquel_pdf_url)) {
            abort(404, 'El troquel todavía no está disponible.');
        }

        return Storage::download($pickup->troquel_pdf_url, ($pickup->code ?? 'troquel').'.pdf', [
            'Content-Type' => 'application/pdf',
        ]);
    }
}
