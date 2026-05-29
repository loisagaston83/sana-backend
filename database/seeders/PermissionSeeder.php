<?php

namespace Database\Seeders;

use App\Auth\Permissions;
use App\Models\User;
use Illuminate\Database\Seeder;
use ReflectionClass;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Siembra el set base de autorización (T02-A, parcial — ciclo 2b):
 *  - TODOS los permisos del catálogo cerrado app/Auth/Permissions.php.
 *  - El rol GLOBAL `super-admin` (roles.team_id = null) que consume el
 *    Gate::before del Ciclo 2a. NO se le asignan permisos: concede todo vía before.
 *
 * Los 5 roles de negocio (Administrativo/Recolector/Operador/Gerencia/Generador,
 * matriz en tasks.md T02-A) quedan FUERA de este ciclo — ver reporte de 2b.
 *
 * Idempotente (firstOrCreate / findOrCreate). Envuelto en withoutAuditing.
 */
class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        User::withoutAuditing(function () {
            // Permisos del catálogo (guard 'web', alineado con el guard por defecto).
            foreach (array_values((new ReflectionClass(Permissions::class))->getConstants()) as $permission) {
                Permission::firstOrCreate(['name' => $permission, 'guard_name' => 'web']);
            }

            // Rol GLOBAL super-admin: se crea con team context null → roles.team_id = null.
            $registrar = app(PermissionRegistrar::class);
            $previousTeam = $registrar->getPermissionsTeamId();
            $registrar->setPermissionsTeamId(null);
            Role::findOrCreate('super-admin', 'web');
            $registrar->setPermissionsTeamId($previousTeam);
        }, globally: true);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
