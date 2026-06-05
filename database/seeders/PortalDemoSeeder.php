<?php

namespace Database\Seeders;

use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\User;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Seeder de DEMO de SANA-9 (portal del Generador). Corre a mano DESPUÉS de
 * RecolectorDemoSeeder + ReceptionDemoSeeder. Vincula al usuario demo
 * `generador@sana.local` con el Generator dueño de los pickups demo del Operador A, así su
 * portal lista esos troqueles. Idempotente.
 *
 * Nota: la DESCARGA del PDF requiere un troquel realmente emitido (flujo del chofer +
 * `queue:work`); los pickups del ReceptionDemoSeeder se crean sin troquel.
 */
class PortalDemoSeeder extends Seeder
{
    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const GENERADOR_EMAIL = 'generador@sana.local';

    public function run(): void
    {
        $opA = Operator::where('cuit', self::OPERATOR_A_CUIT)->firstOr(function () {
            throw new RuntimeException('Falta el Operador A: corré el seed base antes.');
        });

        $user = User::where('email', self::GENERADOR_EMAIL)->firstOr(function () {
            throw new RuntimeException('Falta el usuario '.self::GENERADOR_EMAIL.' (UserSeeder).');
        });

        // Generador dueño de un pickup demo (para que el portal liste algo); si no hay,
        // cae al primer generador del Operador A.
        $pickup = Pickup::withoutGlobalScopes()->where('uuid', 'demo-recep-pickup-1')->first();
        $generatorId = null;

        if ($pickup !== null) {
            $sucursal = GeneratorSucursal::withoutGlobalScopes()->find($pickup->sucursal_id);
            $generatorId = $sucursal?->generator_id;
        }

        $generatorId ??= Generator::withoutGlobalScopes()->where('operator_id', $opA->id)->value('id');

        if ($generatorId === null) {
            throw new RuntimeException('No hay generadores en el Operador A para vincular.');
        }

        $user->generators()->syncWithoutDetaching([$generatorId]);

        $this->command->info('PortalDemoSeeder: '.self::GENERADOR_EMAIL.' vinculado al generador #'.$generatorId.'.');
    }
}
