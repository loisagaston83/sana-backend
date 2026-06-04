<?php

namespace Database\Seeders;

use App\Models\Operator;
use App\Models\Plant;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Siembra las plantas de tratamiento de DEMO (vertical Plants U-1a), para ver el
 * index con datos reales y validar el aislamiento multi-tenant en vivo.
 *
 * 6 plantas: 4 en Operador A + 2 en Operador B. Las de B demuestran el aislamiento:
 * el index de A NO debe mostrarlas.
 *
 * Las 4 de A cubren active true y false (3 activas + 1 inactiva), DETERMINISTAS
 * (hardcodeadas), NO aleatorias: Plant usa `active` boolean (no enum status).
 *
 * Idempotente (firstOrCreate por (operator_id, name) — name no es unique en DB, pero
 * los nombres demo son distintos por operador; NO usa PlantFactory, que genera datos
 * aleatorios incompatibles con la idempotencia). Envuelto en withoutAuditing.
 * Depende de OperatorSeeder (A/B): corre DESPUES en DatabaseSeeder.
 *
 * lat/long decimal(10,7) NOT NULL (REGLA-040): valores WGS84 validos para Argentina.
 */
class PlantSeeder extends Seeder
{
    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const OPERATOR_B_CUIT = '30-71234568-2';

    public function run(): void
    {
        Plant::withoutAuditing(function () {
            $operatorA = Operator::where('cuit', self::OPERATOR_A_CUIT)->first();
            $operatorB = Operator::where('cuit', self::OPERATOR_B_CUIT)->first();

            if ($operatorA === null || $operatorB === null) {
                throw new RuntimeException(
                    'Faltan los operadores base para anclar las plantas demo: '
                    .'corre OperatorSeeder antes de PlantSeeder.'
                );
            }

            foreach ($this->demoPlants($operatorA, $operatorB) as $plant) {
                Plant::firstOrCreate(
                    ['operator_id' => $plant['operator_id'], 'name' => $plant['name']],
                    [
                        'address_street' => $plant['address_street'],
                        'address_number' => $plant['address_number'],
                        'address_city' => $plant['address_city'],
                        'address_province' => $plant['address_province'],
                        'latitude' => $plant['latitude'],
                        'longitude' => $plant['longitude'],
                        'active' => $plant['active'],
                    ],
                );
            }
        }, globally: true);
    }

    /**
     * Matriz de plantas demo. 4 en A (3 activas + 1 inactiva) + 2 en B.
     *
     * @return list<array{operator_id: int, name: string, address_street: string, address_number: string, address_city: string, address_province: string, latitude: string, longitude: string, active: bool}>
     */
    private function demoPlants(Operator $operatorA, Operator $operatorB): array
    {
        $a = $operatorA->id;
        $b = $operatorB->id;

        return [
            // --- Operador A: 4 plantas (3 activas + 1 inactiva) ---
            ['operator_id' => $a, 'name' => 'Planta Norte', 'address_street' => 'Av. General Paz', 'address_number' => '12500', 'address_city' => 'San Martin', 'address_province' => 'Buenos Aires', 'latitude' => '-34.5700000', 'longitude' => '-58.5350000', 'active' => true],
            ['operator_id' => $a, 'name' => 'Planta Sur', 'address_street' => 'Camino de Cintura', 'address_number' => '3400', 'address_city' => 'Lomas de Zamora', 'address_province' => 'Buenos Aires', 'latitude' => '-34.7600000', 'longitude' => '-58.4060000', 'active' => true],
            ['operator_id' => $a, 'name' => 'Planta Oeste', 'address_street' => 'Ruta 7', 'address_number' => '8800', 'address_city' => 'Moreno', 'address_province' => 'Buenos Aires', 'latitude' => '-34.6500000', 'longitude' => '-58.7900000', 'active' => true],
            ['operator_id' => $a, 'name' => 'Planta Anexo Tortuguitas', 'address_street' => 'Ruta 8', 'address_number' => '23100', 'address_city' => 'Tortuguitas', 'address_province' => 'Buenos Aires', 'latitude' => '-34.4670000', 'longitude' => '-58.7600000', 'active' => false],

            // --- Operador B: 2 plantas (prueban el aislamiento; el index de A no las ve) ---
            ['operator_id' => $b, 'name' => 'Planta Central Rosario', 'address_street' => 'Av. Circunvalacion', 'address_number' => '4500', 'address_city' => 'Rosario', 'address_province' => 'Santa Fe', 'latitude' => '-32.9590000', 'longitude' => '-60.6390000', 'active' => true],
            ['operator_id' => $b, 'name' => 'Planta Cordoba', 'address_street' => 'Av. Circunvalacion', 'address_number' => '7200', 'address_city' => 'Cordoba', 'address_province' => 'Cordoba', 'latitude' => '-31.4200000', 'longitude' => '-64.1880000', 'active' => true],
        ];
    }
}
