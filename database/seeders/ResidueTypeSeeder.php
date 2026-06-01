<?php

namespace Database\Seeders;

use App\Models\ResidueType;
use Illuminate\Database\Seeder;

/**
 * Siembra el catálogo GLOBAL de tipos de residuo (T02-C, ADR-0018): exactamente
 * 3 filas A/B/C de la vertical patogénicos. Catálogo compartido entre operadores
 * (sin operator_id, sin FK), por lo que el orden en DatabaseSeeder no es crítico.
 *
 * Idempotente por `code` (updateOrCreate): la segunda corrida actualiza la misma
 * fila, no la recrea. uuid auto-generado por HasUuid en el create.
 *
 * Envuelto en withoutAuditing (consistente con el resto del set de seeders):
 * ResidueType es Auditable, pero la siembra no debe dejar rastro en `audits`.
 */
class ResidueTypeSeeder extends Seeder
{
    /** Catálogo cerrado A/B/C (ADR-0018). hazard_class = null en las 3 filas. */
    private const CATALOG = [
        ['code' => 'A', 'name' => 'Patogénico Tipo A', 'color_code' => 'green'],
        ['code' => 'B', 'name' => 'Patogénico Tipo B', 'color_code' => 'red'],
        ['code' => 'C', 'name' => 'Patogénico Tipo C', 'color_code' => 'yellow'],
    ];

    public function run(): void
    {
        ResidueType::withoutAuditing(function () {
            foreach (self::CATALOG as $type) {
                ResidueType::updateOrCreate(
                    ['code' => $type['code']],
                    [
                        'name' => $type['name'],
                        'color_code' => $type['color_code'],
                        'hazard_class' => null,
                    ],
                );
            }
        }, globally: true);
    }
}
