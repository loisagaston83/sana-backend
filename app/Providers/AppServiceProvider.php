<?php

namespace App\Providers;

use App\Models\User;
use App\Services\Trazabilidad\CorrectionPdfRenderer;
use App\Services\Trazabilidad\DomPdfCorrectionPdfRenderer;
use App\Services\Trazabilidad\DomPdfTroquelRenderer;
use App\Services\Trazabilidad\TroquelRenderer;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // PDF del troquel y de la corrección (ADR-0027): la impl de producción usa
        // DomPDF. Los tests bindean un fake, así no dependen del binario de PDF.
        $this->app->bind(TroquelRenderer::class, DomPdfTroquelRenderer::class);
        $this->app->bind(CorrectionPdfRenderer::class, DomPdfCorrectionPdfRenderer::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Super-admin global (Ciclo 2a, decisión B): concede TODOS los permisos.
        // Devuelve true solo para el super-admin; para cualquier otro usuario
        // devuelve null (NO false) para no cortar el flujo normal de Spatie
        // (su propio Gate::before resuelve los permisos por-team con can()).
        Gate::before(function (?Authorizable $user, string $ability): ?bool {
            if (! $user instanceof User) {
                return null;
            }

            return $user->isGlobalSuperAdmin() ? true : null;
        });
    }
}
