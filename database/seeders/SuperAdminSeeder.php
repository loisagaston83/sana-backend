<?php

namespace Database\Seeders;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Siembra el usuario super-admin (T02-D, adaptado a la decisión B del Ciclo 2a).
 *
 * - Email: desde config('sana.superadmin_email'), con fallback documentado
 *   'superadmin@sana.local' (hasta que exista config/sana.php que lo defina).
 * - Password: desde la env SANA_SUPERADMIN_PASSWORD con FAIL-FAST — si no está,
 *   LANZA y NO siembra. NUNCA se usa una password por default/hardcodeada.
 *   El cast 'hashed' de User la hashea (bcrypt) al asignarla.
 * - Rol: super-admin GLOBAL. La asignación (model_has_roles.team_id es NOT NULL)
 *   se ANCLA al primer operator (Operador A); el Gate::before es indiferente al
 *   ancla porque consulta el rol de forma team-independiente.
 *
 * Idempotente por email. Envuelto en withoutAuditing.
 */
class SuperAdminSeeder extends Seeder
{
    public function run(): void
    {
        // FAIL-FAST: sin password en el entorno NO se siembra (antes de tocar la DB).
        $password = env('SANA_SUPERADMIN_PASSWORD');
        if (blank($password)) {
            throw new RuntimeException(
                'SANA_SUPERADMIN_PASSWORD no está definida en el entorno. El super-admin NO se siembra '
                .'con una password por default: definí SANA_SUPERADMIN_PASSWORD antes de correr este seeder.'
            );
        }

        $email = config('sana.superadmin_email', 'superadmin@sana.local');

        User::withoutAuditing(function () use ($email, $password) {
            // password va en crudo: el cast 'hashed' de User lo hashea (bcrypt).
            $user = User::firstOrCreate(
                ['email' => $email],
                ['name' => 'Super Admin', 'password' => $password],
            );

            if ($user->wasRecentlyCreated) {
                $user->forceFill(['status' => 'active', 'activated_at' => now()])->save();
            }

            $anchor = Operator::orderBy('id')->first();
            if ($anchor === null) {
                throw new RuntimeException(
                    'No hay operadores para anclar la asignación del rol super-admin: '
                    .'corré OperatorSeeder antes de SuperAdminSeeder.'
                );
            }

            // La asignación se ancla al team del primer operator (pivot NOT NULL).
            $registrar = app(PermissionRegistrar::class);
            $previousTeam = $registrar->getPermissionsTeamId();
            $registrar->setPermissionsTeamId($anchor->id);

            if (! $user->hasRole('super-admin')) {
                $user->assignRole('super-admin');
            }

            $registrar->setPermissionsTeamId($previousTeam);
        }, globally: true);
    }
}
