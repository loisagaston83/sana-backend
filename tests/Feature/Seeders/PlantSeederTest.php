<?php

namespace Tests\Feature\Seeders;

use App\Models\Operator;
use App\Models\Plant;
use Database\Seeders\OperatorSeeder;
use Database\Seeders\PlantSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * PlantSeeder — plantas de tratamiento de DEMO (vertical Plants U-1a), para ver el
 * index con datos reales y validar el aislamiento multi-tenant en vivo.
 *
 * 6 plantas: 4 en Operador A + 2 en Operador B. Las de B prueban que el index de A
 * NO las muestra (aislamiento por operator_id directo + global scope de
 * BelongsToOperator).
 *
 * Las 4 de A cubren active true y false (3 activas + 1 inactiva): Plant usa `active`
 * boolean, NO un enum status. Idempotente (firstOrCreate por (operator_id, name) —
 * name no es unique en DB, pero los nombres demo son distintos por operador) y
 * envuelto en withoutAuditing, como VehicleSeeder. Depende de OperatorSeeder (A/B):
 * corre DESPUES en DatabaseSeeder. Driver de tests = SQLite :memory:.
 *
 * RED de TDD: la clase PlantSeeder todavia NO existe -> el seed falla al resolverla
 * (seeder inexistente), NO por falta de A/B (OperatorSeeder se corre primero).
 */
class PlantSeederTest extends TestCase
{
    use RefreshDatabase;

    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const OPERATOR_B_CUIT = '30-71234568-2';

    private const EXPECTED_A = 4;

    private const EXPECTED_B = 2;

    private function seedOperatorsAndPlants(): void
    {
        $this->seed(OperatorSeeder::class);
        $this->seed(PlantSeeder::class);
    }

    private function operatorByCuit(string $cuit): Operator
    {
        return Operator::where('cuit', $cuit)->firstOrFail();
    }

    #[Test]
    public function siembra_4_plantas_en_a_y_2_en_b(): void
    {
        $this->seedOperatorsAndPlants();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $opB = $this->operatorByCuit(self::OPERATOR_B_CUIT);

        $this->assertSame(
            self::EXPECTED_A,
            Plant::where('operator_id', $opA->id)->count(),
            'el Operador A debe tener 4 plantas demo'
        );
        $this->assertSame(
            self::EXPECTED_B,
            Plant::where('operator_id', $opB->id)->count(),
            'el Operador B debe tener 2 plantas demo (aislamiento multi-tenant)'
        );
    }

    #[Test]
    public function el_operador_a_tiene_activas_e_inactivas(): void
    {
        $this->seedOperatorsAndPlants();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $activos = Plant::where('operator_id', $opA->id)->pluck('active')->unique()->all();

        $this->assertEqualsCanonicalizing(
            [true, false],
            $activos,
            'las plantas de A deben cubrir active true y false'
        );
    }

    #[Test]
    public function los_nombres_no_se_repiten_por_operador(): void
    {
        $this->seedOperatorsAndPlants();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $nombres = Plant::where('operator_id', $opA->id)->pluck('name');

        $this->assertSame(
            $nombres->count(),
            $nombres->unique()->count(),
            'los nombres de las plantas de A no se repiten (clave de idempotencia operator_id+name)'
        );
    }

    #[Test]
    public function es_idempotente(): void
    {
        $this->seedOperatorsAndPlants();
        $this->seed(PlantSeeder::class); // segunda corrida

        $this->assertSame(
            self::EXPECTED_A + self::EXPECTED_B,
            Plant::count(),
            'las plantas demo no se duplican en una segunda corrida'
        );
    }

    #[Test]
    public function no_genera_audits(): void
    {
        $this->seedOperatorsAndPlants();

        // withoutAuditing efectivo: el seed no deja rastro en audits.
        $this->assertDatabaseCount('audits', 0);
    }
}
