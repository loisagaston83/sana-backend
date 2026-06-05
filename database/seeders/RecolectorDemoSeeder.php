<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Plant;
use App\Models\PickupTag;
use App\Models\ResidueType;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\User;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Seeder de DEMO de SANA-4 (PWA del Recolector). NO va en DatabaseSeeder: se corre a
 * mano (`php artisan db:seed --class=RecolectorDemoSeeder`) DESPUÉS del seed base, para
 * que el chofer demo (chofer.a1@sana.local) tenga una ruta publicada HOY y F1
 * (GET /me/route-today) muestre datos reales.
 *
 * Arma, en el Operador A: tipos de residuo esperados en 3 sucursales (pivote P60), un
 * responsable activo por sucursal, una ruta publicada de hoy asignada al driver de
 * chofer.a1 con esas 3 paradas en orden, y 5 etiquetas de talonario asignadas al
 * driver. Idempotente: si ya hay ruta publicada de hoy para ese driver, no duplica.
 */
class RecolectorDemoSeeder extends Seeder
{
    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const RECOLECTOR_EMAIL = 'chofer.a1@sana.local';

    public function run(): void
    {
        Route::withoutAuditing(function () {
            $operatorA = Operator::where('cuit', self::OPERATOR_A_CUIT)->firstOr(function () {
                throw new RuntimeException('Falta el Operador A: corré el seed base antes (php artisan db:seed --force).');
            });

            $user = User::where('email', self::RECOLECTOR_EMAIL)->firstOr(function () {
                throw new RuntimeException('Falta el usuario '.self::RECOLECTOR_EMAIL.': corré DriverSeeder (seed base) antes.');
            });

            $driver = Driver::withoutGlobalScopes()
                ->where('operator_id', $operatorA->id)
                ->where('user_id', $user->id)
                ->firstOr(function () {
                    throw new RuntimeException('Falta el driver de '.self::RECOLECTOR_EMAIL.' en el Operador A.');
                });

            $plant = $this->firstInOperator(Plant::class, $operatorA->id, 'planta');
            $vehicle = $this->firstInOperator(Vehicle::class, $operatorA->id, 'vehículo');

            $sucursales = GeneratorSucursal::withoutGlobalScopes()
                ->where('operator_id', $operatorA->id)
                ->orderBy('id')
                ->take(3)
                ->get();

            if ($sucursales->count() < 1) {
                throw new RuntimeException('No hay sucursales en el Operador A para armar las paradas.');
            }

            $residueTypes = ResidueType::where('active', true)->get();

            // 1) Tipos esperados por sucursal (P60) + responsable activo por sucursal.
            foreach ($sucursales as $sucursal) {
                $sucursal->residueTypes()->syncWithoutDetaching($residueTypes->pluck('id')->all());

                $hasResponsible = GeneratorResponsible::withoutGlobalScopes()
                    ->where('sucursal_id', $sucursal->id)
                    ->where('active', true)
                    ->exists();

                if (! $hasResponsible) {
                    GeneratorResponsible::create([
                        'sucursal_id' => $sucursal->id,
                        'name' => 'Responsable '.$sucursal->alias,
                        'dni' => (string) random_int(20000000, 45000000),
                        'email' => 'responsable.'.$sucursal->id.'@sana.local',
                        'active' => true,
                    ]);
                }
            }

            // 2) Ruta publicada de HOY asignada al driver (idempotente).
            $today = now()->toDateString();
            $existing = Route::withoutGlobalScopes()
                ->where('driver_id', $driver->id)
                ->whereDate('scheduled_at', $today)
                ->whereIn('status', [Route::STATUS_PUBLISHED, Route::STATUS_IN_PROGRESS])
                ->first();

            if ($existing === null) {
                $route = Route::create([
                    'operator_id' => $operatorA->id,
                    'plant_id' => $plant->id,
                    'driver_id' => $driver->id,
                    'vehicle_id' => $vehicle->id,
                    'scheduled_at' => $today,
                    'notes' => 'Ruta demo SANA-4 (Recolector).',
                ]);

                $order = 1;
                foreach ($sucursales as $sucursal) {
                    RouteStop::create([
                        'route_id' => $route->id,
                        'sucursal_id' => $sucursal->id,
                        'sequence_order' => $order++,
                        'estimated_duration_min' => 20,
                    ]);
                }

                $route->markPublished();
            }

            // 3) Etiquetas del talonario asignadas al driver (idempotentes por code).
            for ($i = 1; $i <= 5; $i++) {
                $code = sprintf('OP-A-DEMO-%04d', $i);
                $tag = PickupTag::withoutGlobalScopes()->where('code', $code)->first();

                if ($tag === null) {
                    $tag = PickupTag::create(['code' => $code, 'operator_id' => $operatorA->id]);
                    $tag->forceFill([
                        'status' => PickupTag::STATUS_ASSIGNED,
                        'assigned_to_driver_id' => $driver->id,
                        'assigned_at' => now(),
                    ])->save();
                }
            }

            $this->command->info('RecolectorDemoSeeder: ruta publicada de hoy lista para '.self::RECOLECTOR_EMAIL.'.');
        }, globally: true);
    }

    /**
     * @param  class-string<\Illuminate\Database\Eloquent\Model>  $modelClass
     */
    private function firstInOperator(string $modelClass, int $operatorId, string $label)
    {
        $row = $modelClass::withoutGlobalScopes()->where('operator_id', $operatorId)->orderBy('id')->first();

        if ($row === null) {
            throw new RuntimeException("No hay {$label} en el Operador A para la ruta demo.");
        }

        return $row;
    }
}
