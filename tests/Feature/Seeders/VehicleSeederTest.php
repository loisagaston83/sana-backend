<?php

namespace Tests\Feature\Seeders;

use App\Models\Operator;
use App\Models\Vehicle;
use Database\Seeders\OperatorSeeder;
use Database\Seeders\VehicleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * VehicleSeeder — vehiculos de DEMO de la flota (vertical Vehicles U-1a), para ver
 * el index con datos reales y validar el aislamiento multi-tenant en vivo.
 *
 * 11 vehiculos: 8 en Operador A + 3 en Operador B. Los de B prueban que el index
 * de A NO los muestra (aislamiento por operator_id directo + global scope de
 * BelongsToOperator).
 *
 * Los 8 de A cubren los 3 estados reales del enum (active/in_maintenance/retired)
 * para que la grilla y el Resource ejerciten todos los estados. Idempotente
 * (firstOrCreate por (operator_id, plate) — el unique scoped de la migracion, NO
 * global) y envuelto en withoutAuditing, como GeneratorSeeder. Depende de
 * OperatorSeeder (A/B) ya ejecutado: corre DESPUES en DatabaseSeeder. Driver de
 * tests = SQLite :memory:; audit.console activo en TestCase.
 *
 * RED de TDD: la clase VehicleSeeder todavia NO existe -> el seed falla al
 * resolverla (seeder inexistente), NO por falta de A/B (OperatorSeeder se corre
 * primero, dejando A/B sembrados).
 */
class VehicleSeederTest extends TestCase
{
    use RefreshDatabase;

    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const OPERATOR_B_CUIT = '30-71234568-2';

    private const EXPECTED_A = 8;

    private const EXPECTED_B = 3;

    /**
     * Siembra A/B primero (dependencia dura del VehicleSeeder) y recien despues los
     * vehiculos. Asi el RED falla por seeder inexistente, no por A/B ausentes.
     */
    private function seedOperatorsAndVehicles(): void
    {
        $this->seed(OperatorSeeder::class);
        $this->seed(VehicleSeeder::class);
    }

    private function operatorByCuit(string $cuit): Operator
    {
        return Operator::where('cuit', $cuit)->firstOrFail();
    }

    #[Test]
    public function siembra_8_vehiculos_en_a_y_3_en_b(): void
    {
        $this->seedOperatorsAndVehicles();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $opB = $this->operatorByCuit(self::OPERATOR_B_CUIT);

        $this->assertSame(
            self::EXPECTED_A,
            Vehicle::where('operator_id', $opA->id)->count(),
            'el Operador A debe tener 8 vehiculos demo'
        );
        $this->assertSame(
            self::EXPECTED_B,
            Vehicle::where('operator_id', $opB->id)->count(),
            'el Operador B debe tener 3 vehiculos demo (aislamiento multi-tenant)'
        );
    }

    #[Test]
    public function el_operador_a_cubre_los_tres_estados(): void
    {
        $this->seedOperatorsAndVehicles();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $estados = Vehicle::where('operator_id', $opA->id)->pluck('status')->unique()->all();

        $this->assertEqualsCanonicalizing(
            ['active', 'in_maintenance', 'retired'],
            $estados,
            'los 8 vehiculos de A deben cubrir los 3 estados del enum'
        );
    }

    #[Test]
    public function las_patentes_no_se_repiten_por_operador(): void
    {
        $this->seedOperatorsAndVehicles();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $opB = $this->operatorByCuit(self::OPERATOR_B_CUIT);

        $platesA = Vehicle::where('operator_id', $opA->id)->pluck('plate');
        $platesB = Vehicle::where('operator_id', $opB->id)->pluck('plate');

        $this->assertSame(
            $platesA->count(),
            $platesA->unique()->count(),
            'las patentes del Operador A no se repiten (unique scoped operator_id+plate)'
        );
        $this->assertSame(
            $platesB->count(),
            $platesB->unique()->count(),
            'las patentes del Operador B no se repiten'
        );
    }

    #[Test]
    public function es_idempotente(): void
    {
        $this->seedOperatorsAndVehicles();
        $this->seed(VehicleSeeder::class); // segunda corrida

        $this->assertSame(
            self::EXPECTED_A + self::EXPECTED_B,
            Vehicle::count(),
            'los vehiculos demo no se duplican en una segunda corrida'
        );
    }

    #[Test]
    public function no_genera_audits(): void
    {
        $this->seedOperatorsAndVehicles();

        // withoutAuditing efectivo: el seed no deja rastro en audits.
        $this->assertDatabaseCount('audits', 0);
    }
}
