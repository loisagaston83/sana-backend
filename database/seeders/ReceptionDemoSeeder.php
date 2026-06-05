<?php

namespace Database\Seeders;

use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\Plant;
use App\Models\Reception;
use App\Models\ResidueType;
use App\Models\Route;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Seeder de DEMO de SANA-5 (Recepción en planta). NO va en DatabaseSeeder: se corre a mano
 * (`php artisan db:seed --class=ReceptionDemoSeeder`) DESPUÉS de RecolectorDemoSeeder (que
 * arma la ruta y las sucursales del Operador A).
 *
 * Deja, en el Operador A, dos Pickups `completed`: uno con recepción ya reconciliada (con
 * discrepancia flaggeada, para mostrar el caso) y otro SIN recepción (para que aparezca en
 * `GET /receptions/pending-pickups` y el Operador pueda recibirlo en vivo). Idempotente por
 * uuid de los pickups demo.
 */
class ReceptionDemoSeeder extends Seeder
{
    private const OPERATOR_A_CUIT = '30-71234567-4';

    public function run(): void
    {
        Reception::withoutAuditing(function () {
            $opA = Operator::where('cuit', self::OPERATOR_A_CUIT)->firstOr(function () {
                throw new RuntimeException('Falta el Operador A: corré el seed base antes (php artisan db:seed --force).');
            });

            $route = Route::withoutGlobalScopes()
                ->where('operator_id', $opA->id)
                ->whereIn('status', [Route::STATUS_PUBLISHED, Route::STATUS_IN_PROGRESS, Route::STATUS_COMPLETED])
                ->latest()
                ->firstOr(function () {
                    throw new RuntimeException('Falta una ruta del Operador A: corré RecolectorDemoSeeder antes.');
                });

            $sucursales = GeneratorSucursal::withoutGlobalScopes()
                ->where('operator_id', $opA->id)->orderBy('id')->take(2)->get();
            $residueType = ResidueType::where('active', true)->firstOrFail();
            $plant = Plant::withoutGlobalScopes()->where('operator_id', $opA->id)->firstOrFail();

            if ($sucursales->count() < 2) {
                throw new RuntimeException('Se necesitan al menos 2 sucursales en el Operador A.');
            }

            // Dos pickups completados (80 kg declarados cada uno).
            foreach ($sucursales as $i => $sucursal) {
                $uuid = 'demo-recep-pickup-'.($i + 1);
                if (Pickup::withoutGlobalScopes()->where('uuid', $uuid)->exists()) {
                    continue;
                }

                $pickup = Pickup::create([
                    'uuid' => $uuid,
                    'operator_id' => $opA->id,
                    'route_id' => $route->id,
                    'sucursal_id' => $sucursal->id,
                    'arrived_at' => now()->subHours(3),
                    'completed_at' => now()->subHours(3),
                ]);
                $pickup->items()->create([
                    'residue_type_id' => $residueType->id,
                    'bag_count' => 3,
                    'declared_weight_kg' => 80.00,
                ]);
                $pickup->complete();
            }

            // Recepción reconciliada del pickup 1 (recibió 92 kg → +15% → flaggeada).
            $first = Pickup::withoutGlobalScopes()->where('uuid', 'demo-recep-pickup-1')->first();
            if ($first !== null && ! Reception::withoutGlobalScopes()->where('pickup_id', $first->id)->exists()) {
                $declared = (float) $first->items()->sum('declared_weight_kg');
                $received = 92.0;
                $pct = round((($received - $declared) / $declared) * 100, 2);

                $reception = Reception::create([
                    'operator_id' => $opA->id,
                    'pickup_id' => $first->id,
                    'plant_id' => $plant->id,
                    'declared_weight_kg' => $declared,
                    'pickup_tag_code' => 'OP-A-DEMO-0001',
                ]);
                $reception->forceFill([
                    'received_weight_kg' => $received,
                    'discrepancy_pct' => $pct,
                    'discrepancy_flagged' => abs($pct) > 5.0,
                    'discrepancy_notes' => 'Pesó más de lo declarado (demo).',
                    'received_at' => now()->subHours(2),
                ])->save();
            }

            $this->command->info('ReceptionDemoSeeder: 1 recepción reconciliada + 1 pickup pendiente de recibir en el Operador A.');
        }, globally: true);
    }
}
