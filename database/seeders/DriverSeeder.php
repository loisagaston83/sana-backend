<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;

/**
 * Siembra los choferes de DEMO de la flota (vertical Drivers U-1a), para ver el
 * index con datos reales y validar el aislamiento multi-tenant en vivo.
 *
 * 11 choferes: 8 en Operador A + 3 en Operador B. Los de B demuestran el
 * aislamiento: el index de A NO debe mostrarlos.
 *
 * Cada chofer necesita un user PROPIO (FK NOT NULL + unique (operator_id, user_id),
 * modelo B / ADR-0014). El seeder crea 11 users demo dedicados (chofer.aN/bN@
 * sana.local) con: cuenta ACTIVA + membresia ACTIVA en operator_user + rol
 * Recolector GLOBAL anclado al operador (model_has_roles.team_id = operador), y
 * recien despues los drivers. Password desde SANA_DEMO_PASSWORD con FAIL-FAST
 * (misma politica que UserSeeder; nunca password por default).
 *
 * Los 8 de A cubren los 3 estados del enum (active x4, on_leave x2, inactive x2),
 * DETERMINISTAS (hardcodeados), NO aleatorios. NO usa DriverFactory (que fabrica un
 * Operator inline incompatible con anclar a A/B y con la idempotencia).
 *
 * Idempotente (firstOrCreate de user por email + firstOrCreate de driver por
 * (operator_id, user_id)) y envuelto en withoutAuditing. Depende de PermissionSeeder
 * + RoleSeeder (rol Recolector) + OperatorSeeder (A/B): corre DESPUES en
 * DatabaseSeeder.
 */
class DriverSeeder extends Seeder
{
    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const OPERATOR_B_CUIT = '30-71234568-2';

    public function run(): void
    {
        // FAIL-FAST: sin password en el entorno NO se siembra (antes de tocar la DB).
        $password = env('SANA_DEMO_PASSWORD');
        if (blank($password)) {
            throw new RuntimeException(
                'SANA_DEMO_PASSWORD no esta definida en el entorno. Los choferes demo NO se siembran '
                .'con una password por default: defini SANA_DEMO_PASSWORD antes de correr este seeder.'
            );
        }

        Driver::withoutAuditing(function () use ($password) {
            $operatorA = Operator::where('cuit', self::OPERATOR_A_CUIT)->first();
            $operatorB = Operator::where('cuit', self::OPERATOR_B_CUIT)->first();

            if ($operatorA === null || $operatorB === null) {
                throw new RuntimeException(
                    'Faltan los operadores base para anclar los choferes demo: '
                    .'corre OperatorSeeder antes de DriverSeeder.'
                );
            }

            $registrar = app(PermissionRegistrar::class);
            $previousTeam = $registrar->getPermissionsTeamId();

            foreach ($this->demoDrivers($operatorA, $operatorB) as $demo) {
                /** @var Operator $operator */
                $operator = $demo['operator'];

                // 1) User propio del chofer (password en crudo: el cast 'hashed' lo hashea).
                $user = User::firstOrCreate(
                    ['email' => $demo['email']],
                    ['name' => $demo['first_name'].' '.$demo['last_name'], 'password' => $password],
                );

                if ($user->wasRecentlyCreated) {
                    $user->forceFill(['status' => 'active', 'activated_at' => now()])->save();
                }

                // 2) Membresia ACTIVA en el operador (idempotente).
                if (! $user->operators()->where('operators.id', $operator->id)->exists()) {
                    $user->operators()->attach($operator->id, [
                        'joined_at' => now(),
                        'status' => 'active',
                    ]);
                }

                // 3) Rol Recolector GLOBAL anclado al team del operador (pivot NOT NULL).
                $registrar->setPermissionsTeamId($operator->id);
                if (! $user->hasRole('Recolector')) {
                    $user->assignRole('Recolector');
                }

                // 4) Driver anclado al operador + user (idempotente por el unique compuesto).
                Driver::firstOrCreate(
                    ['operator_id' => $operator->id, 'user_id' => $user->id],
                    [
                        'first_name' => $demo['first_name'],
                        'last_name' => $demo['last_name'],
                        'dni' => $demo['dni'],
                        'phone' => $demo['phone'],
                        'license_number' => $demo['license_number'],
                        'license_class' => $demo['license_class'],
                        'license_expires_at' => $demo['license_expires_at'],
                        'weekly_days_off' => $demo['weekly_days_off'],
                        'status' => $demo['status'],
                    ],
                );
            }

            $registrar->setPermissionsTeamId($previousTeam);
        }, globally: true);
    }

    /**
     * Matriz de choferes demo. 8 en A (active x4, on_leave x2, inactive x2) + 3 en B.
     *
     * @return list<array{operator: Operator, email: string, first_name: string, last_name: string, dni: string, phone: string, license_number: string, license_class: string, license_expires_at: string, weekly_days_off: list<string>, status: string}>
     */
    private function demoDrivers(Operator $operatorA, Operator $operatorB): array
    {
        return [
            // --- Operador A: 8 choferes (active x4, on_leave x2, inactive x2) ---
            ['operator' => $operatorA, 'email' => 'chofer.a1@sana.local', 'first_name' => 'Carlos', 'last_name' => 'Gomez', 'dni' => '20111222', 'phone' => '+54 11 4001-0001', 'license_number' => 'LIC-A00001', 'license_class' => 'C', 'license_expires_at' => '2027-03-15', 'weekly_days_off' => ['saturday', 'sunday'], 'status' => 'active'],
            ['operator' => $operatorA, 'email' => 'chofer.a2@sana.local', 'first_name' => 'Marta', 'last_name' => 'Fernandez', 'dni' => '24333444', 'phone' => '+54 11 4001-0002', 'license_number' => 'LIC-A00002', 'license_class' => 'D2', 'license_expires_at' => '2026-11-30', 'weekly_days_off' => ['sunday'], 'status' => 'active'],
            ['operator' => $operatorA, 'email' => 'chofer.a3@sana.local', 'first_name' => 'Jorge', 'last_name' => 'Ramirez', 'dni' => '27555666', 'phone' => '+54 11 4001-0003', 'license_number' => 'LIC-A00003', 'license_class' => 'C', 'license_expires_at' => '2028-01-20', 'weekly_days_off' => ['saturday', 'sunday'], 'status' => 'active'],
            ['operator' => $operatorA, 'email' => 'chofer.a4@sana.local', 'first_name' => 'Lucia', 'last_name' => 'Sosa', 'dni' => '30777888', 'phone' => '+54 11 4001-0004', 'license_number' => 'LIC-A00004', 'license_class' => 'B1', 'license_expires_at' => '2027-07-10', 'weekly_days_off' => ['wednesday', 'sunday'], 'status' => 'active'],
            ['operator' => $operatorA, 'email' => 'chofer.a5@sana.local', 'first_name' => 'Diego', 'last_name' => 'Martinez', 'dni' => '26999000', 'phone' => '+54 11 4001-0005', 'license_number' => 'LIC-A00005', 'license_class' => 'D2', 'license_expires_at' => '2026-09-05', 'weekly_days_off' => ['saturday', 'sunday'], 'status' => 'on_leave'],
            ['operator' => $operatorA, 'email' => 'chofer.a6@sana.local', 'first_name' => 'Sofia', 'last_name' => 'Diaz', 'dni' => '28121314', 'phone' => '+54 11 4001-0006', 'license_number' => 'LIC-A00006', 'license_class' => 'C', 'license_expires_at' => '2027-12-01', 'weekly_days_off' => ['sunday'], 'status' => 'on_leave'],
            ['operator' => $operatorA, 'email' => 'chofer.a7@sana.local', 'first_name' => 'Hector', 'last_name' => 'Lopez', 'dni' => '22151617', 'phone' => '+54 11 4001-0007', 'license_number' => 'LIC-A00007', 'license_class' => 'C', 'license_expires_at' => '2026-05-25', 'weekly_days_off' => ['saturday', 'sunday'], 'status' => 'inactive'],
            ['operator' => $operatorA, 'email' => 'chofer.a8@sana.local', 'first_name' => 'Valeria', 'last_name' => 'Romero', 'dni' => '31181920', 'phone' => '+54 11 4001-0008', 'license_number' => 'LIC-A00008', 'license_class' => 'B1', 'license_expires_at' => '2028-04-18', 'weekly_days_off' => ['friday', 'saturday'], 'status' => 'inactive'],

            // --- Operador B: 3 choferes (prueban el aislamiento; el index de A no los ve) ---
            ['operator' => $operatorB, 'email' => 'chofer.b1@sana.local', 'first_name' => 'Raul', 'last_name' => 'Acosta', 'dni' => '23212223', 'phone' => '+54 11 4002-0001', 'license_number' => 'LIC-B00001', 'license_class' => 'C', 'license_expires_at' => '2027-08-08', 'weekly_days_off' => ['saturday', 'sunday'], 'status' => 'active'],
            ['operator' => $operatorB, 'email' => 'chofer.b2@sana.local', 'first_name' => 'Natalia', 'last_name' => 'Benitez', 'dni' => '29242526', 'phone' => '+54 11 4002-0002', 'license_number' => 'LIC-B00002', 'license_class' => 'D2', 'license_expires_at' => '2026-10-12', 'weekly_days_off' => ['sunday'], 'status' => 'active'],
            ['operator' => $operatorB, 'email' => 'chofer.b3@sana.local', 'first_name' => 'Pablo', 'last_name' => 'Suarez', 'dni' => '25272829', 'phone' => '+54 11 4002-0003', 'license_number' => 'LIC-B00003', 'license_class' => 'C', 'license_expires_at' => '2027-02-28', 'weekly_days_off' => ['saturday', 'sunday'], 'status' => 'on_leave'],
        ];
    }
}
