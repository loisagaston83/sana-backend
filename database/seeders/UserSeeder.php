<?php

namespace Database\Seeders;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Siembra los usuarios de DEMO multi-perfil (uno por rol de negocio), para poder
 * probar la plataforma con cada perfil sin crear usuarios a mano.
 *
 * 6 usuarios: 5 en Operador A (Administrativo/Recolector/Operador/Gerencia/
 * Generador) + 1 Administrativo en Operador B. El de B demuestra el aislamiento
 * multi-tenant: su rol NO cruza al Operador A.
 *
 * Cada usuario queda con: cuenta ACTIVA + membresía ACTIVA en operator_user +
 * rol de negocio GLOBAL anclado a su operador (model_has_roles.team_id =
 * operador), exactamente como lo exige ResolveOperator + el flujo normal de
 * Spatie por team.
 *
 * - Password: desde la env SANA_DEMO_PASSWORD con FAIL-FAST — si no está, LANZA
 *   y NO siembra. NUNCA una password por default (misma política que
 *   SuperAdminSeeder). El cast 'hashed' de User la hashea (bcrypt).
 * - Depende de RoleSeeder (roles de negocio) y OperatorSeeder (operadores) ya
 *   ejecutados: corre DESPUÉS de SuperAdminSeeder en DatabaseSeeder.
 *
 * Idempotente (firstOrCreate + guards de membership/rol). Envuelto en
 * withoutAuditing.
 */
class UserSeeder extends Seeder
{
    /** CUITs de los operadores base (definidos en OperatorSeeder). */
    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const OPERATOR_B_CUIT = '30-71234568-2';

    public function run(): void
    {
        // FAIL-FAST: sin password en el entorno NO se siembra (antes de tocar la DB).
        $password = env('SANA_DEMO_PASSWORD');
        if (blank($password)) {
            throw new RuntimeException(
                'SANA_DEMO_PASSWORD no está definida en el entorno. Los usuarios demo NO se siembran '
                .'con una password por default: definí SANA_DEMO_PASSWORD antes de correr este seeder.'
            );
        }

        User::withoutAuditing(function () use ($password) {
            $operatorA = Operator::where('cuit', self::OPERATOR_A_CUIT)->first();
            $operatorB = Operator::where('cuit', self::OPERATOR_B_CUIT)->first();

            if ($operatorA === null || $operatorB === null) {
                throw new RuntimeException(
                    'Faltan los operadores base para anclar los usuarios demo: '
                    .'corré OperatorSeeder antes de UserSeeder.'
                );
            }

            // email => [name, rol de negocio GLOBAL, operador de anclaje].
            $demoUsers = [
                ['email' => 'administrativo@sana.local', 'name' => 'Administrativo Demo', 'role' => 'Administrativo', 'operator' => $operatorA],
                ['email' => 'recolector@sana.local', 'name' => 'Recolector Demo', 'role' => 'Recolector', 'operator' => $operatorA],
                ['email' => 'operador@sana.local', 'name' => 'Operador Demo', 'role' => 'Operador', 'operator' => $operatorA],
                ['email' => 'gerencia@sana.local', 'name' => 'Gerencia Demo', 'role' => 'Gerencia', 'operator' => $operatorA],
                ['email' => 'generador@sana.local', 'name' => 'Generador Demo', 'role' => 'Generador', 'operator' => $operatorA],
                ['email' => 'administrativo.b@sana.local', 'name' => 'Administrativo B Demo', 'role' => 'Administrativo', 'operator' => $operatorB],
            ];

            $registrar = app(PermissionRegistrar::class);
            $previousTeam = $registrar->getPermissionsTeamId();

            foreach ($demoUsers as $demo) {
                // password va en crudo: el cast 'hashed' de User lo hashea (bcrypt).
                $user = User::firstOrCreate(
                    ['email' => $demo['email']],
                    ['name' => $demo['name'], 'password' => $password],
                );

                if ($user->wasRecentlyCreated) {
                    $user->forceFill(['status' => 'active', 'activated_at' => now()])->save();
                }

                /** @var Operator $operator */
                $operator = $demo['operator'];

                // Membresía ACTIVA (idempotente: solo si no existe ya en este operador).
                if (! $user->operators()->where('operators.id', $operator->id)->exists()) {
                    $user->operators()->attach($operator->id, [
                        'joined_at' => now(),
                        'status' => 'active',
                    ]);
                }

                // Rol de negocio GLOBAL anclado al team del operador (pivot NOT NULL).
                $registrar->setPermissionsTeamId($operator->id);
                if (! $user->hasRole($demo['role'])) {
                    $user->assignRole($demo['role']);
                }
            }

            $registrar->setPermissionsTeamId($previousTeam);
        }, globally: true);
    }
}
