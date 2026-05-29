<?php

namespace Database\Seeders;

use App\Models\Operator;
use Illuminate\Database\Seeder;

/**
 * Siembra operadores base (T02-B). Dos operadores para tests de aislamiento
 * multi-tenant; el PRIMERO (Operador A, menor id) es el ancla de la asignación
 * del rol super-admin (SuperAdminSeeder).
 *
 * Idempotente por CUIT. Envuelto en withoutAuditing.
 */
class OperatorSeeder extends Seeder
{
    public function run(): void
    {
        Operator::withoutAuditing(function () {
            Operator::firstOrCreate(
                ['cuit' => '30-71234567-4'],
                ['business_name' => 'Operador A S.A.', 'status' => 'active'],
            );

            Operator::firstOrCreate(
                ['cuit' => '30-71234568-2'],
                ['business_name' => 'Operador B S.A.', 'status' => 'active'],
            );
        }, globally: true);
    }
}
