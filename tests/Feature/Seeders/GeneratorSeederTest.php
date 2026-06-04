<?php

namespace Tests\Feature\Seeders;

use App\Models\Generator;
use App\Models\Operator;
use Database\Seeders\GeneratorSeeder;
use Database\Seeders\OperatorSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * GeneratorSeeder — generadores de DEMO del operador activo (vertical Generators
 * U-1a), para poder ver el index con datos reales y validar el aislamiento
 * multi-tenant en vivo.
 *
 * 11 generadores: 8 en Operador A + 3 en Operador B. Los de B prueban que el
 * index de A NO los muestra (aislamiento por operator_id directo + global scope
 * de BelongsToOperator).
 *
 * Los 8 de A cubren los 4 estados reales del enum (prospect/active/suspended/
 * inactive) para que la grilla y el Resource ejerciten todos los estados.
 *
 * Idempotente (firstOrCreate por cuit — UNIQUE GLOBAL) y envuelto en
 * withoutAuditing, como UserSeeder. Depende de OperatorSeeder (A/B) ya ejecutado:
 * corre DESPUES de OperatorSeeder en DatabaseSeeder. Driver de tests = SQLite
 * :memory:; audit.console activo en TestCase (no_genera_audits es significativo).
 *
 * RED de TDD: la clase GeneratorSeeder todavia NO existe -> el seed falla al
 * resolverla (seeder inexistente), NO por falta de A/B (OperatorSeeder se corre
 * primero, dejando A/B sembrados).
 */
class GeneratorSeederTest extends TestCase
{
    use RefreshDatabase;

    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const OPERATOR_B_CUIT = '30-71234568-2';

    private const EXPECTED_A = 8;

    private const EXPECTED_B = 3;

    /**
     * Siembra A/B primero (dependencia dura del GeneratorSeeder) y recien despues
     * los generadores. Asi el RED falla por seeder inexistente, no por A/B ausentes.
     */
    private function seedOperatorsAndGenerators(): void
    {
        $this->seed(OperatorSeeder::class);
        $this->seed(GeneratorSeeder::class);
    }

    private function operatorByCuit(string $cuit): Operator
    {
        return Operator::where('cuit', $cuit)->firstOrFail();
    }

    #[Test]
    public function siembra_8_generadores_en_a_y_3_en_b(): void
    {
        $this->seedOperatorsAndGenerators();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $opB = $this->operatorByCuit(self::OPERATOR_B_CUIT);

        $this->assertSame(
            self::EXPECTED_A,
            Generator::where('operator_id', $opA->id)->count(),
            'el Operador A debe tener 8 generadores demo'
        );
        $this->assertSame(
            self::EXPECTED_B,
            Generator::where('operator_id', $opB->id)->count(),
            'el Operador B debe tener 3 generadores demo (aislamiento multi-tenant)'
        );
    }

    #[Test]
    public function el_operador_a_cubre_los_cuatro_estados(): void
    {
        $this->seedOperatorsAndGenerators();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $estados = Generator::where('operator_id', $opA->id)->pluck('status')->unique()->all();

        $this->assertEqualsCanonicalizing(
            ['prospect', 'active', 'suspended', 'inactive'],
            $estados,
            'los 8 generadores de A deben cubrir los 4 estados del enum'
        );
    }

    #[Test]
    public function los_cuit_no_se_repiten(): void
    {
        $this->seedOperatorsAndGenerators();

        $cuits = Generator::pluck('cuit');

        $this->assertSame(
            self::EXPECTED_A + self::EXPECTED_B,
            $cuits->count(),
            'deben existir 11 generadores demo en total'
        );
        $this->assertSame(
            $cuits->count(),
            $cuits->unique()->count(),
            'el cuit es UNIQUE GLOBAL: no debe haber repetidos'
        );
    }

    #[Test]
    public function es_idempotente(): void
    {
        $this->seedOperatorsAndGenerators();
        $this->seed(GeneratorSeeder::class); // segunda corrida

        $this->assertSame(
            self::EXPECTED_A + self::EXPECTED_B,
            Generator::count(),
            'los generadores demo no se duplican en una segunda corrida'
        );
    }

    #[Test]
    public function no_genera_audits(): void
    {
        $this->seedOperatorsAndGenerators();

        // withoutAuditing efectivo: el seed no deja rastro en audits.
        $this->assertDatabaseCount('audits', 0);
    }
}
