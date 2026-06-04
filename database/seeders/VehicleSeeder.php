<?php

namespace Database\Seeders;

use App\Models\Operator;
use App\Models\Vehicle;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Siembra los vehiculos de DEMO de la flota (vertical Vehicles U-1a), para ver el
 * index con datos reales y validar el aislamiento multi-tenant en vivo.
 *
 * 11 vehiculos: 8 en Operador A + 3 en Operador B. Los de B demuestran el
 * aislamiento: el index de A NO debe mostrarlos (filtro por operator_id directo +
 * global scope de BelongsToOperator).
 *
 * Los 8 de A cubren los 3 estados reales del enum (active/in_maintenance/retired),
 * DETERMINISTAS (hardcodeados), NO aleatorios: el test el_operador_a_cubre_los_tres_
 * estados seria flaky si dependiera de randomElement. Reparto: active x4,
 * in_maintenance x2, retired x2.
 *
 * Depende de OperatorSeeder (A/B) ya ejecutado: corre DESPUES en DatabaseSeeder.
 * Idempotente (firstOrCreate por (operator_id, plate) — el unique scoped de la
 * migracion; NO usa la factory, que genera plate aleatoria incompatible con
 * idempotencia). Envuelto en withoutAuditing, igual que GeneratorSeeder.
 *
 * Patentes distintas entre todos los vehiculos demo. El unique es scoped
 * (operator_id, plate), asi que el reuso cross-operador seria legal; no se ejercita
 * para mantener el demo simple.
 */
class VehicleSeeder extends Seeder
{
    /** CUITs de los operadores base (definidos en OperatorSeeder). */
    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const OPERATOR_B_CUIT = '30-71234568-2';

    public function run(): void
    {
        Vehicle::withoutAuditing(function () {
            $operatorA = Operator::where('cuit', self::OPERATOR_A_CUIT)->first();
            $operatorB = Operator::where('cuit', self::OPERATOR_B_CUIT)->first();

            if ($operatorA === null || $operatorB === null) {
                throw new RuntimeException(
                    'Faltan los operadores base para anclar los vehiculos demo: '
                    .'corre OperatorSeeder antes de VehicleSeeder.'
                );
            }

            foreach ($this->demoVehicles($operatorA, $operatorB) as $vehicle) {
                Vehicle::firstOrCreate(
                    ['operator_id' => $vehicle['operator_id'], 'plate' => $vehicle['plate']],
                    [
                        'brand' => $vehicle['brand'],
                        'model' => $vehicle['model'],
                        'year' => $vehicle['year'],
                        'vehicle_type' => $vehicle['vehicle_type'],
                        'max_capacity_kg' => $vehicle['max_capacity_kg'],
                        'status' => $vehicle['status'],
                    ],
                );
            }
        }, globally: true);
    }

    /**
     * Matriz de vehiculos demo. 8 en A (3 estados: active x4, in_maintenance x2,
     * retired x2) + 3 en B.
     *
     * @return list<array{operator_id: int, plate: string, brand: string, model: string, year: int, vehicle_type: string, max_capacity_kg: float, status: string}>
     */
    private function demoVehicles(Operator $operatorA, Operator $operatorB): array
    {
        $a = $operatorA->id;
        $b = $operatorB->id;

        return [
            // --- Operador A: 8 vehiculos (active x4, in_maintenance x2, retired x2) ---
            ['operator_id' => $a, 'plate' => 'AA101BC', 'brand' => 'Mercedes-Benz', 'model' => 'Atego 1726', 'year' => 2021, 'vehicle_type' => 'truck_large', 'max_capacity_kg' => 4500.00, 'status' => 'active'],
            ['operator_id' => $a, 'plate' => 'AA102BD', 'brand' => 'Iveco', 'model' => 'Tector 170E', 'year' => 2020, 'vehicle_type' => 'truck_medium', 'max_capacity_kg' => 3200.00, 'status' => 'active'],
            ['operator_id' => $a, 'plate' => 'AA103BE', 'brand' => 'Volkswagen', 'model' => 'Delivery 9.170', 'year' => 2022, 'vehicle_type' => 'truck_small', 'max_capacity_kg' => 1800.00, 'status' => 'active'],
            ['operator_id' => $a, 'plate' => 'AA104BF', 'brand' => 'Ford', 'model' => 'Ranger XL', 'year' => 2023, 'vehicle_type' => 'pickup', 'max_capacity_kg' => 1000.00, 'status' => 'active'],
            ['operator_id' => $a, 'plate' => 'AA105BG', 'brand' => 'Scania', 'model' => 'P 280', 'year' => 2019, 'vehicle_type' => 'truck_large', 'max_capacity_kg' => 5000.00, 'status' => 'in_maintenance'],
            ['operator_id' => $a, 'plate' => 'AA106BH', 'brand' => 'Renault', 'model' => 'Master Furgon', 'year' => 2018, 'vehicle_type' => 'truck_small', 'max_capacity_kg' => 1500.00, 'status' => 'in_maintenance'],
            ['operator_id' => $a, 'plate' => 'AA107BJ', 'brand' => 'Iveco', 'model' => 'Daily 70C', 'year' => 2016, 'vehicle_type' => 'truck_medium', 'max_capacity_kg' => 2800.00, 'status' => 'retired'],
            ['operator_id' => $a, 'plate' => 'AA108BK', 'brand' => 'Ford', 'model' => 'Cargo 1722', 'year' => 2015, 'vehicle_type' => 'truck_large', 'max_capacity_kg' => 4200.00, 'status' => 'retired'],

            // --- Operador B: 3 vehiculos (prueban el aislamiento; el index de A no los ve) ---
            ['operator_id' => $b, 'plate' => 'BB201CD', 'brand' => 'Mercedes-Benz', 'model' => 'Accelo 1016', 'year' => 2022, 'vehicle_type' => 'truck_medium', 'max_capacity_kg' => 3000.00, 'status' => 'active'],
            ['operator_id' => $b, 'plate' => 'BB202CE', 'brand' => 'Volkswagen', 'model' => 'Constellation 17', 'year' => 2021, 'vehicle_type' => 'truck_large', 'max_capacity_kg' => 4800.00, 'status' => 'active'],
            ['operator_id' => $b, 'plate' => 'BB203CF', 'brand' => 'Toyota', 'model' => 'Hilux SR', 'year' => 2023, 'vehicle_type' => 'pickup', 'max_capacity_kg' => 1000.00, 'status' => 'in_maintenance'],
        ];
    }
}
