<?php

namespace App\Providers;

use App\Models\User;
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
        //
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
