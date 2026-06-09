<?php

namespace Database\Seeders;

use App\Auth\Permissions;
use App\Models\User;
use Illuminate\Database\Seeder;
use ReflectionClass;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Siembra los 5 roles de NEGOCIO GLOBALES (roles.team_id = null) con la matriz
 * de permisos T02-A. Corre DESPUÉS de PermissionSeeder (los roles referencian
 * permisos ya existentes).
 *
 * Misma FORMA que el super-admin (rol global), SCOPE OPUESTO: estos roles NO
 * cruzan tenants — al asignarse a un usuario, el pivot model_has_roles.team_id
 * los ancla a un operador y el flujo normal de Spatie filtra por ese team. Este
 * seeder SOLO define los roles + sus permisos; NO asigna roles a usuarios.
 *
 * Idempotente (findOrCreate + syncPermissions). Envuelto en withoutAuditing.
 */
class RoleSeeder extends Seeder
{
    public function run(): void
    {
        // Matriz T02-A. Administrativo = "todos los de SANA-1" (prefijos);
        // el resto, permisos explícitos del catálogo.
        $matrix = [
            // route_template./pickup_request. son prefijos exclusivos del Administrativo.
            // Los route.* se listan explícitos para NO incluir route.view_own (que es del
            // Recolector): el prefijo 'route.' lo capturaría.
            'Administrativo' => array_merge(
                $this->permissionsByPrefix(['user.', 'generator.', 'vehicle.', 'driver.', 'plant.', 'route_template.', 'pickup_request.', 'pickup_correction.']),
                [
                    // Asignación de roles a usuarios del operador (ADR-0028).
                    Permissions::ROLE_ASSIGN,
                    Permissions::ROUTE_VIEW,
                    Permissions::ROUTE_CREATE,
                    Permissions::ROUTE_UPDATE,
                    Permissions::ROUTE_PUBLISH,
                    Permissions::ROUTE_CLOSE,
                    Permissions::ROUTE_DELETE,
                ],
            ),
            'Recolector' => [Permissions::ROUTE_VIEW_OWN, Permissions::PICKUP_CREATE, Permissions::PICKUP_COMPLETE],
            'Operador' => [Permissions::RECEPTION_CREATE, Permissions::RECEPTION_RECONCILE],
            'Gerencia' => [Permissions::DASHBOARD_VIEW, Permissions::REPORT_VIEW_ALL],
            'Generador' => [Permissions::TROQUEL_VIEW, Permissions::REPORT_VIEW],
        ];

        User::withoutAuditing(function () use ($matrix) {
            $registrar = app(PermissionRegistrar::class);
            $previousTeam = $registrar->getPermissionsTeamId();
            $registrar->setPermissionsTeamId(null); // roles GLOBALES → team_id null

            foreach ($matrix as $roleName => $permissions) {
                $role = Role::findOrCreate($roleName, 'web');
                $role->syncPermissions($permissions); // sync = set exacto, idempotente
            }

            $registrar->setPermissionsTeamId($previousTeam);
        }, globally: true);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /**
     * Permisos del catálogo cuyo nombre empieza con alguno de los prefijos dados.
     *
     * @param  list<string>  $prefixes
     * @return list<string>
     */
    private function permissionsByPrefix(array $prefixes): array
    {
        $all = array_values((new ReflectionClass(Permissions::class))->getConstants());

        return array_values(array_filter($all, function (string $permission) use ($prefixes) {
            foreach ($prefixes as $prefix) {
                if (str_starts_with($permission, $prefix)) {
                    return true;
                }
            }

            return false;
        }));
    }
}
