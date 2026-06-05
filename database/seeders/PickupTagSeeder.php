<?php

namespace Database\Seeders;

use App\Models\Driver;
use App\Models\PickupTag;
use Illuminate\Database\Seeder;

/**
 * Siembra un talonario (5 etiquetas asignadas) para CADA chofer ACTIVO de cada operador,
 * de modo que cualquier ruta que se arme por la app tenga etiquetas disponibles en el
 * select "Etiqueta del talonario" de la PWA (F2). Sin esto, solo el chofer demo de
 * RecolectorDemoSeeder tiene talonario y el resto ve el select vacío.
 *
 * Solo choferes `active`: los on_leave/inactive no se asignan a rutas. Códigos
 * DETERMINISTAS por (operador, driver) → idempotente (firstOrCreate por code). El
 * operator_id se setea explícito (= el del driver). Envuelto en withoutAuditing.
 *
 * Depende de DriverSeeder: corre DESPUÉS en DatabaseSeeder.
 */
class PickupTagSeeder extends Seeder
{
    private const TAGS_POR_CHOFER = 5;

    public function run(): void
    {
        PickupTag::withoutAuditing(function () {
            $drivers = Driver::withoutGlobalScopes()->where('status', 'active')->get();

            foreach ($drivers as $driver) {
                for ($i = 1; $i <= self::TAGS_POR_CHOFER; $i++) {
                    $code = sprintf('TLN-%02d-%03d-%04d', $driver->operator_id, $driver->id, $i);

                    if (PickupTag::withoutGlobalScopes()->where('code', $code)->exists()) {
                        continue;
                    }

                    $tag = PickupTag::create(['code' => $code, 'operator_id' => $driver->operator_id]);
                    $tag->forceFill([
                        'status' => PickupTag::STATUS_ASSIGNED,
                        'assigned_to_driver_id' => $driver->id,
                        'assigned_at' => now(),
                    ])->save();
                }
            }
        }, globally: true);
    }
}
