<?php

namespace Tests\Feature\Models;

use App\Exceptions\CrossTenantAssignmentException;
use App\Models\Generator;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Test del modelo GeneratorResponsible (T03) — entidad TRANSITIVA, hija de
 * GeneratorSucursal.
 *
 * Consume el mecanismo N4-padre (tenantParentRelation() => 'sucursal'): hereda
 * el operator_id de la Sucursal (que ya lo tiene denormalizado, Gate 1) — un
 * solo salto. NO toca BelongsToOperator. Tag de auditoría = operator_id, sin
 * override (auditoría en GeneratorResponsibleAuditingTest).
 *
 * PRIMERA entidad del proyecto SIN SoftDeletes: la baja lógica es la columna
 * `active` (boolean default true), no un deleted_at. unique compuesto
 * (sucursal_id, dni) (patrón 13): una persona no se carga dos veces en la misma
 * sucursal, pero sí puede estar en sucursales distintas.
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 *
 * En RED (modelo inexistente) GeneratorResponsible::create revienta con
 * Class "App\Models\GeneratorResponsible" not found — causa inequívoca.
 */
class GeneratorResponsibleTest extends TestCase
{
    use RefreshDatabase;

    private function makeOperatorId(): int
    {
        return Operator::create([
            'business_name' => 'Operador',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ])->id;
    }

    /** Crea una GeneratorSucursal bajo un operador (Generator + Sucursal, operator_id heredado). */
    private function makeSucursal(int $operatorId): GeneratorSucursal
    {
        $generator = Generator::create([
            'operator_id' => $operatorId,
            'business_name' => 'Generador padre',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
            'category' => 'hospital',
            'size' => 'medium',
            'sector' => 'private',
        ]);

        return GeneratorSucursal::create([
            'generator_id' => $generator->id,
            'alias' => 'Sede Central',
            'address_street' => 'Av. Siempre Viva',
            'address_number' => '742',
            'address_city' => 'Springfield',
            'address_province' => 'Buenos Aires',
            'address_postal_code' => 'B1000',
            'latitude' => -34.6037000,
            'longitude' => -58.3816000,
            'jurisdiction' => 'baires_provincia',
        ]);
    }

    /** Atributos válidos de responsible para un sucursal_id dado. SIN operator_id (lo hereda del padre). */
    private function responsibleAttributes(int $sucursalId, array $overrides = []): array
    {
        return array_merge([
            'sucursal_id' => $sucursalId,
            'name' => 'Juan Pérez',
            'dni' => '30'.random_int(100000, 999999),
        ], $overrides);
    }

    // === BARE ===

    #[Test]
    public function se_crea_con_atributos_validos(): void
    {
        $operatorId = $this->makeOperatorId();
        $sucursal = $this->makeSucursal($operatorId);

        $responsible = GeneratorResponsible::create($this->responsibleAttributes($sucursal->id, [
            'name' => 'María Gómez',
            'dni' => '27888777',
            'role' => 'Jefa de Residuos',
            'phone' => '11-5555-5555',
            'email' => 'maria@example.test',
        ]));

        $this->assertDatabaseHas('generator_responsibles', [
            'id' => $responsible->id,
            'sucursal_id' => $sucursal->id,
            'operator_id' => $operatorId,
            'dni' => '27888777',
        ]);

        $fresh = GeneratorResponsible::find($responsible->id);

        $this->assertSame($sucursal->id, $fresh->sucursal_id);
        $this->assertSame($operatorId, $fresh->operator_id);
        $this->assertSame('María Gómez', $fresh->name);
        $this->assertSame('27888777', $fresh->dni);
        $this->assertSame('Jefa de Residuos', $fresh->role);
        $this->assertSame('maria@example.test', $fresh->email);
    }

    #[Test]
    public function active_default_true_cuando_no_se_pasa(): void
    {
        $sucursal = $this->makeSucursal($this->makeOperatorId());

        $responsible = GeneratorResponsible::create($this->responsibleAttributes($sucursal->id));

        $fresh = GeneratorResponsible::find($responsible->id);

        $this->assertTrue($fresh->active, 'active debe defaultear a true (default de la migración + cast boolean)');
    }

    #[Test]
    public function baja_logica_via_active_false_no_borra_fila(): void
    {
        $sucursal = $this->makeSucursal($this->makeOperatorId());

        $responsible = GeneratorResponsible::create($this->responsibleAttributes($sucursal->id));

        $responsible->update(['active' => false]);

        // NO hay softDeletes: la fila sigue presente, solo cambia active.
        $this->assertDatabaseHas('generator_responsibles', [
            'id' => $responsible->id,
            'active' => false,
        ]);
        $this->assertDatabaseCount('generator_responsibles', 1);
        $this->assertNotNull(GeneratorResponsible::find($responsible->id), 'la fila no debe desaparecer (no es soft delete)');
    }

    #[Test]
    public function unique_sucursal_dni_within_scope(): void
    {
        // Dos sucursales distintas (mismo operador alcanza: el unique es por
        // sucursal_id, no por operador) + un dni.
        $operatorId = $this->makeOperatorId();
        $sucursalA = $this->makeSucursal($operatorId);
        $sucursalB = $this->makeSucursal($operatorId);
        $this->assertNotSame($sucursalA->id, $sucursalB->id, 'precondición: las dos sucursales deben ser distintas');

        $dni = '30555444';

        GeneratorResponsible::create($this->responsibleAttributes($sucursalA->id, ['dni' => $dni]));

        // (b) misma persona (dni) en sucursal DISTINTA → PERMITIDO. Se afirma ANTES
        // del expectException para que un fallo de (b) no sea tragado como (a).
        $respB = GeneratorResponsible::create($this->responsibleAttributes($sucursalB->id, ['dni' => $dni]));
        $this->assertNotNull($respB->id, '(b) mismo dni en sucursal DISTINTA debe permitirse (patrón 13)');
        $this->assertSame($sucursalB->id, $respB->sucursal_id);

        // (a) MISMA sucursal + MISMO dni → viola el unique compuesto (patrón 13).
        $this->expectException(QueryException::class);
        GeneratorResponsible::create($this->responsibleAttributes($sucursalA->id, ['dni' => $dni]));
    }

    #[Test]
    public function sucursal_es_belongs_to(): void
    {
        $sucursal = $this->makeSucursal($this->makeOperatorId());

        $responsible = GeneratorResponsible::create($this->responsibleAttributes($sucursal->id));

        $this->assertInstanceOf(GeneratorSucursal::class, $responsible->sucursal, 'sucursal() debe devolver una GeneratorSucursal (belongsTo)');
        $this->assertSame($sucursal->id, $responsible->sucursal->id);
    }

    // === N4-PADRE: herencia de operator_id desde la Sucursal padre ===

    #[Test]
    public function hereda_operator_id_del_padre(): void
    {
        // Blindaje: desfasamos con operators dummy para que el operator_id de la
        // sucursal padre sea NO trivial (no 1).
        $this->makeOperatorId();
        $this->makeOperatorId();
        $operatorId = $this->makeOperatorId();
        $this->assertGreaterThan(1, $operatorId, 'blindaje: el operator_id del padre debe ser no trivial');

        $sucursal = $this->makeSucursal($operatorId);

        // SOLO sucursal_id: sin operator_id explícito, sin Operator bindeado.
        $responsible = GeneratorResponsible::create($this->responsibleAttributes($sucursal->id));

        $this->assertSame(
            $operatorId,
            $responsible->operator_id,
            'operator_id debe heredarse de la Sucursal padre (N4-padre, un salto)'
        );
    }

    #[Test]
    public function explicito_que_choca_con_padre_lanza_conflict(): void
    {
        $opParent = $this->makeOperatorId();
        $opOther = $this->makeOperatorId();
        $sucursal = $this->makeSucursal($opParent);

        $caught = false;
        try {
            GeneratorResponsible::create($this->responsibleAttributes($sucursal->id, [
                'operator_id' => $opOther,
            ]));
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'explícito ≠ padre debía tirar CrossTenantAssignmentException (conflict)');
        $this->assertDatabaseCount('generator_responsibles', 0);
    }

    #[Test]
    public function bindeado_que_choca_con_padre_lanza_conflict(): void
    {
        $opParent = $this->makeOperatorId();
        $opBound = $this->makeOperatorId();
        // La Sucursal padre se crea ANTES de bindear (si no, su propio N4-padre chocaría).
        $sucursal = $this->makeSucursal($opParent);

        $this->app->instance(Operator::class, Operator::find($opBound));

        $caught = false;
        try {
            GeneratorResponsible::create($this->responsibleAttributes($sucursal->id));
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'bindeado ≠ padre debía tirar CrossTenantAssignmentException (conflict)');
        $this->assertDatabaseCount('generator_responsibles', 0);
    }

    #[Test]
    public function padre_no_resoluble_lanza_excepcion(): void
    {
        // sucursal_id apuntando a una Sucursal inexistente: el resolver debe tirar
        // missingContext ANTES de la FK, no un QueryException críptico.
        $caught = false;
        try {
            GeneratorResponsible::create($this->responsibleAttributes(999999));
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'padre inexistente debía tirar CrossTenantAssignmentException (missingContext)');
        $this->assertDatabaseCount('generator_responsibles', 0);
    }
}
