<?php

namespace Database\Seeders;

use App\Models\Generator;
use App\Models\Operator;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * Siembra los generadores de DEMO del vertical Generators (U-1a), para ver el
 * index con datos reales y validar el aislamiento multi-tenant en vivo.
 *
 * 11 generadores: 8 en Operador A + 3 en Operador B. Los de B demuestran el
 * aislamiento: el index de A NO debe mostrarlos (filtro por operator_id directo +
 * global scope de BelongsToOperator).
 *
 * Los 8 de A cubren los 4 estados reales del enum (prospect/active/suspended/
 * inactive), 2 por estado, para que la grilla y el Resource ejerciten todos los
 * estados. Los estados son DETERMINISTAS (hardcodeados acá), NO aleatorios: el
 * test el_operador_a_cubre_los_cuatro_estados seria flaky si dependiera de
 * randomElement.
 *
 * Depende de OperatorSeeder (A/B) ya ejecutado: corre DESPUES en DatabaseSeeder.
 * Idempotente (firstOrCreate por cuit — UNIQUE GLOBAL; NO usa la factory, que
 * genera cuit aleatorio incompatible con idempotencia). Envuelto en
 * withoutAuditing, igual que UserSeeder.
 *
 * CUITs de los generadores en rango 30-72xxxxxxx-D: NO colisionan con los de los
 * operadores base (30-71234567-4 / 30-71234568-2) ni entre si. El digito
 * verificador es ilustrativo (no hay validacion de CUIT en SANA-1; deuda U-4).
 */
class GeneratorSeeder extends Seeder
{
    /** CUITs de los operadores base (definidos en OperatorSeeder). */
    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const OPERATOR_B_CUIT = '30-71234568-2';

    public function run(): void
    {
        Generator::withoutAuditing(function () {
            $operatorA = Operator::where('cuit', self::OPERATOR_A_CUIT)->first();
            $operatorB = Operator::where('cuit', self::OPERATOR_B_CUIT)->first();

            if ($operatorA === null || $operatorB === null) {
                throw new RuntimeException(
                    'Faltan los operadores base para anclar los generadores demo: '
                    .'corre OperatorSeeder antes de GeneratorSeeder.'
                );
            }

            foreach ($this->demoGenerators($operatorA, $operatorB) as $generator) {
                Generator::firstOrCreate(
                    ['cuit' => $generator['cuit']],
                    [
                        'operator_id' => $generator['operator_id'],
                        'business_name' => $generator['business_name'],
                        'category' => $generator['category'],
                        'size' => $generator['size'],
                        'sector' => $generator['sector'],
                        'status' => $generator['status'],
                    ],
                );
            }
        }, globally: true);
    }

    /**
     * Matriz de generadores demo. 8 en A (2 por cada estado del enum) + 3 en B.
     *
     * @return list<array{cuit: string, operator_id: int, business_name: string, category: string, size: string, sector: string, status: string}>
     */
    private function demoGenerators(Operator $operatorA, Operator $operatorB): array
    {
        $a = $operatorA->id;
        $b = $operatorB->id;

        return [
            // --- Operador A: 8 generadores, 2 por estado (prospect/active/suspended/inactive) ---
            ['cuit' => '30-72000001-1', 'operator_id' => $a, 'business_name' => 'Hospital General San Martin', 'category' => 'hospital', 'size' => 'large', 'sector' => 'public', 'status' => 'prospect'],
            ['cuit' => '30-72000002-2', 'operator_id' => $a, 'business_name' => 'Clinica Modelo del Sur', 'category' => 'clinic', 'size' => 'medium', 'sector' => 'private', 'status' => 'prospect'],
            ['cuit' => '30-72000003-3', 'operator_id' => $a, 'business_name' => 'Laboratorio Bioquimico Norte', 'category' => 'lab', 'size' => 'small', 'sector' => 'private', 'status' => 'active'],
            ['cuit' => '30-72000004-4', 'operator_id' => $a, 'business_name' => 'Sanatorio Las Lomas', 'category' => 'clinic', 'size' => 'large', 'sector' => 'private', 'status' => 'active'],
            ['cuit' => '30-72000005-5', 'operator_id' => $a, 'business_name' => 'Farmacia Central Hospitalaria', 'category' => 'pharmacy', 'size' => 'small', 'sector' => 'private', 'status' => 'suspended'],
            ['cuit' => '30-72000006-6', 'operator_id' => $a, 'business_name' => 'Veterinaria Patitas', 'category' => 'vet', 'size' => 'small', 'sector' => 'private', 'status' => 'suspended'],
            ['cuit' => '30-72000007-7', 'operator_id' => $a, 'business_name' => 'Consultorio Odontologico Plaza', 'category' => 'office', 'size' => 'small', 'sector' => 'private', 'status' => 'inactive'],
            ['cuit' => '30-72000008-8', 'operator_id' => $a, 'business_name' => 'Centro de Diagnostico Integral', 'category' => 'other', 'size' => 'medium', 'sector' => 'public', 'status' => 'inactive'],

            // --- Operador B: 3 generadores (prueban el aislamiento; el index de A no los ve) ---
            ['cuit' => '30-72000101-9', 'operator_id' => $b, 'business_name' => 'Hospital Regional del Este', 'category' => 'hospital', 'size' => 'large', 'sector' => 'public', 'status' => 'active'],
            ['cuit' => '30-72000102-0', 'operator_id' => $b, 'business_name' => 'Clinica Privada Belgrano', 'category' => 'clinic', 'size' => 'medium', 'sector' => 'private', 'status' => 'active'],
            ['cuit' => '30-72000103-1', 'operator_id' => $b, 'business_name' => 'Laboratorio Analisis Rapido', 'category' => 'lab', 'size' => 'small', 'sector' => 'private', 'status' => 'prospect'],
        ];
    }
}
