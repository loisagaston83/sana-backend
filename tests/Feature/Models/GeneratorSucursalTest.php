<?php

namespace Tests\Feature\Models;

use App\Exceptions\CrossTenantAssignmentException;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Test del modelo GeneratorSucursal (T03 ciclo N4-padre) — entidad TRANSITIVA.
 *
 * GeneratorSucursal NO cuelga directo del Operator: cuelga del Generator (FK
 * generator_id) y su operator_id está DENORMALIZADO (Gate 1). El operator_id NO
 * sale del request ni se setea a mano: lo HEREDA del Generator padre vía el
 * mecanismo N4-padre de BelongsToOperator (tenantParentRelation() => 'generator').
 *
 * Patrón de tag idéntico a los hijos directos (Generator/Vehicle/Plant/Driver):
 * tag = operator_id, sin override (auditoría en GeneratorSucursalAuditingTest).
 *
 * business_hours es json nullable → cast 'array'. jurisdiction es enum SIN
 * default → NOT NULL (patrón 8). lat/long decimal(10,7) NOT NULL (REGLA-040).
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 *
 * En RED (modelo inexistente) GeneratorSucursal::create revienta con
 * Class "App\Models\GeneratorSucursal" not found — causa inequívoca.
 */
class GeneratorSucursalTest extends TestCase
{
    use RefreshDatabase;

    private function makeOperatorId(): int
    {
        return Operator::create([
            'business_name' => 'Operador',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ])->id;
    }

    private function makeGenerator(int $operatorId): Generator
    {
        return Generator::create([
            'operator_id' => $operatorId,
            'business_name' => 'Generador padre',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
            'category' => 'hospital',
            'size' => 'medium',
            'sector' => 'private',
        ]);
    }

    /** Atributos válidos de sucursal para un generator_id dado. SIN operator_id (lo hereda del padre). */
    private function sucursalAttributes(int $generatorId, array $overrides = []): array
    {
        return array_merge([
            'generator_id' => $generatorId,
            'alias' => 'Sede Central',
            'address_street' => 'Av. Siempre Viva',
            'address_number' => '742',
            'address_city' => 'Springfield',
            'address_province' => 'Buenos Aires',
            'address_postal_code' => 'B1000',
            'latitude' => -34.6037000,
            'longitude' => -58.3816000,
            'jurisdiction' => 'baires_provincia',
        ], $overrides);
    }

    // === BARE ===

    #[Test]
    public function se_crea_con_atributos_validos(): void
    {
        $operatorId = $this->makeOperatorId();
        $generator = $this->makeGenerator($operatorId);

        $sucursal = GeneratorSucursal::create($this->sucursalAttributes($generator->id, [
            'alias' => 'Anexo Florida',
            'address_city' => 'Rosario',
            'business_hours' => ['mon' => '8-12'],
            'pickup_window' => '8-12',
            'special_instructions' => 'tocar timbre',
        ]));

        $this->assertDatabaseHas('generator_sucursales', [
            'id' => $sucursal->id,
            'generator_id' => $generator->id,
            'operator_id' => $operatorId,
            'alias' => 'Anexo Florida',
        ]);

        $fresh = GeneratorSucursal::find($sucursal->id);

        $this->assertSame($generator->id, $fresh->generator_id);
        $this->assertSame($operatorId, $fresh->operator_id);
        $this->assertSame('Anexo Florida', $fresh->alias);
        $this->assertSame('Rosario', $fresh->address_city);
        $this->assertSame(['mon' => '8-12'], $fresh->business_hours);
        $this->assertSame('8-12', $fresh->pickup_window);
    }

    #[Test]
    public function business_hours_se_castea_a_array(): void
    {
        $operatorId = $this->makeOperatorId();
        $generator = $this->makeGenerator($operatorId);

        $sucursal = GeneratorSucursal::create($this->sucursalAttributes($generator->id, [
            'business_hours' => ['mon' => '9-17', 'sat' => 'cerrado'],
        ]));

        $fresh = GeneratorSucursal::find($sucursal->id);

        $this->assertIsArray($fresh->business_hours, 'business_hours debe castearse a array (no string JSON)');
        $this->assertEquals(['mon' => '9-17', 'sat' => 'cerrado'], $fresh->business_hours);
    }

    #[Test]
    public function active_default_true_cuando_no_se_pasa(): void
    {
        $generator = $this->makeGenerator($this->makeOperatorId());

        $sucursal = GeneratorSucursal::create($this->sucursalAttributes($generator->id));

        $fresh = GeneratorSucursal::find($sucursal->id);

        $this->assertTrue($fresh->active, 'active debe defaultear a true (default de la migración + cast boolean)');
    }

    #[Test]
    public function soft_delete_setea_deleted_at(): void
    {
        $generator = $this->makeGenerator($this->makeOperatorId());

        $sucursal = GeneratorSucursal::create($this->sucursalAttributes($generator->id));

        $sucursal->delete();

        $this->assertSoftDeleted('generator_sucursales', ['id' => $sucursal->id]);
        $this->assertNotNull(GeneratorSucursal::withTrashed()->find($sucursal->id)->deleted_at);
    }

    #[Test]
    public function coordenadas_obligatorias(): void
    {
        $generator = $this->makeGenerator($this->makeOperatorId());

        $attributes = $this->sucursalAttributes($generator->id);
        unset($attributes['latitude'], $attributes['longitude']);

        $this->expectException(QueryException::class);

        GeneratorSucursal::create($attributes);
    }

    #[Test]
    public function jurisdiction_obligatoria(): void
    {
        // jurisdiction es enum SIN default (patrón 8): omitirla revienta en DB.
        $generator = $this->makeGenerator($this->makeOperatorId());

        $attributes = $this->sucursalAttributes($generator->id);
        unset($attributes['jurisdiction']);

        $this->expectException(QueryException::class);

        GeneratorSucursal::create($attributes);
    }

    #[Test]
    public function generator_es_belongs_to(): void
    {
        $generator = $this->makeGenerator($this->makeOperatorId());

        $sucursal = GeneratorSucursal::create($this->sucursalAttributes($generator->id));

        $this->assertInstanceOf(Generator::class, $sucursal->generator, 'generator() debe devolver un Generator (belongsTo)');
        $this->assertSame($generator->id, $sucursal->generator->id);
    }

    // === N4-PADRE: herencia de operator_id desde el Generator padre ===

    #[Test]
    public function hereda_operator_id_del_padre(): void
    {
        // Blindaje: desfasamos con operators dummy para que el operator_id del
        // padre sea NO trivial (no 1) — así "heredó del padre" no se confunde
        // con "agarró 1 por casualidad".
        $this->makeOperatorId();
        $this->makeOperatorId();
        $operatorId = $this->makeOperatorId();
        $this->assertGreaterThan(1, $operatorId, 'blindaje: el operator_id del padre debe ser no trivial');

        $generator = $this->makeGenerator($operatorId);

        // SOLO generator_id: sin operator_id explícito, sin Operator bindeado.
        $sucursal = GeneratorSucursal::create($this->sucursalAttributes($generator->id));

        $this->assertSame(
            $operatorId,
            $sucursal->operator_id,
            'operator_id debe heredarse del Generator padre (N4-padre)'
        );
    }

    #[Test]
    public function explicito_que_coincide_con_padre_permite(): void
    {
        $operatorId = $this->makeOperatorId();
        $generator = $this->makeGenerator($operatorId);

        $sucursal = GeneratorSucursal::create($this->sucursalAttributes($generator->id, [
            'operator_id' => $operatorId,
        ]));

        $this->assertSame($operatorId, $sucursal->operator_id, 'explícito == padre → OK');
    }

    #[Test]
    public function explicito_que_choca_con_padre_lanza_conflict(): void
    {
        $opParent = $this->makeOperatorId();
        $opOther = $this->makeOperatorId();
        $generator = $this->makeGenerator($opParent);

        $caught = false;
        try {
            GeneratorSucursal::create($this->sucursalAttributes($generator->id, [
                'operator_id' => $opOther,
            ]));
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'explícito ≠ padre debía tirar CrossTenantAssignmentException (conflict)');
        $this->assertDatabaseCount('generator_sucursales', 0);
    }

    #[Test]
    public function bindeado_que_choca_con_padre_lanza_conflict(): void
    {
        $opParent = $this->makeOperatorId();
        $opBound = $this->makeOperatorId();
        // El Generator padre se crea ANTES de bindear (si no, su propio N3 chocaría).
        $generator = $this->makeGenerator($opParent);

        $this->app->instance(Operator::class, Operator::find($opBound));

        $caught = false;
        try {
            GeneratorSucursal::create($this->sucursalAttributes($generator->id));
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'bindeado ≠ padre debía tirar CrossTenantAssignmentException (conflict)');
        $this->assertDatabaseCount('generator_sucursales', 0);
    }

    #[Test]
    public function bindeado_que_coincide_con_padre_permite(): void
    {
        $opParent = $this->makeOperatorId();
        $generator = $this->makeGenerator($opParent);

        $this->app->instance(Operator::class, Operator::find($opParent));

        $sucursal = GeneratorSucursal::create($this->sucursalAttributes($generator->id));

        $this->assertSame($opParent, $sucursal->operator_id, 'bindeado == padre → OK, operator_id = padre');
    }

    #[Test]
    public function padre_no_resoluble_lanza_excepcion(): void
    {
        // generator_id apuntando a un Generator inexistente: el resolver debe
        // tirar excepción CLARA (missingContext) ANTES de la FK, no un
        // QueryException críptico de violación de foreign key.
        $caught = false;
        try {
            GeneratorSucursal::create($this->sucursalAttributes(999999));
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'padre inexistente debía tirar CrossTenantAssignmentException (missingContext)');
        $this->assertDatabaseCount('generator_sucursales', 0);
    }
}
