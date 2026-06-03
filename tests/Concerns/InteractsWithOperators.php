<?php

namespace Tests\Concerns;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

trait InteractsWithOperators
{
    /**
     * Crea un Operator con business_name y CUIT únicos (cuit es NOT NULL unique).
     * uuid/status se autogeneran (HasUuid + default 'active').
     */
    protected function createOperator(string $businessName = 'Operador Test'): Operator
    {
        static $seq = 0;
        $seq++;

        return Operator::create([
            'business_name' => $businessName,
            // CUIT sintético único por operador; no se valida dígito verificador en el modelo.
            'cuit' => sprintf('30-71%06d-4', $seq),
        ]);
    }

    /**
     * Inserta membresía en operator_user (DB cruda, igual que el patrón existente).
     */
    protected function addMembership(User $user, Operator $operator, string $status = 'active'): void
    {
        DB::table('operator_user')->insert([
            'operator_id' => $operator->id,
            'user_id' => $user->id,
            'joined_at' => now(),
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Asigna un rol con permisos al user DENTRO del team del operador (Spatie
     * teams=true). Mismo patrón que SuperAdminGateTest (caso "admin de A"):
     * setear el team context PRIMERO, crear permisos y rol en ese team, darle los
     * permisos al rol y asignarlo al user. El rol y la asignación quedan scopeados
     * a $operator (deuda V18: el team context debe estar activo al asignar).
     */
    protected function assignRoleInOperator(User $user, Operator $operator, string $roleName, array $permissions = []): void
    {
        app(PermissionRegistrar::class)->setPermissionsTeamId($operator->id);

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission);
        }

        $role = Role::findOrCreate($roleName);
        $role->givePermissionTo($permissions);

        $user->assignRole($role);
    }
}
