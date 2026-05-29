<?php

namespace App\Providers;

use App\Models\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;
use Spatie\Permission\PermissionRegistrar;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Rol GLOBAL que concede todos los permisos (decisión B). team_id = null en
     * la tabla roles; la verificación es team-independiente (ver boot()).
     */
    private const SUPER_ADMIN_ROLE = 'super-admin';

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

            return $this->isGlobalSuperAdmin($user) ? true : null;
        });
    }

    /**
     * ¿El usuario tiene el rol GLOBAL super-admin? Consulta team-independiente:
     * se desactiva temporalmente el scoping por team de Spatie (mismo patrón que
     * el propio paquete usa internamente) para que el match por nombre del rol no
     * dependa del team context activo ni del team_id del pivot de asignación.
     */
    private function isGlobalSuperAdmin(User $user): bool
    {
        $registrar = app(PermissionRegistrar::class);
        $teamsEnabled = $registrar->teams;
        $registrar->teams = false;

        try {
            return $user->roles()
                ->where('name', self::SUPER_ADMIN_ROLE)
                ->exists();
        } finally {
            $registrar->teams = $teamsEnabled;
        }
    }
}
