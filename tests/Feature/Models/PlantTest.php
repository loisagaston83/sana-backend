<?php

namespace Tests\Feature\Models;

use App\Exceptions\CrossTenantAssignmentException;
use App\Models\Operator;
use App\Models\Plant;
use App\Models\ResidueType;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Test del modelo Plant (T03 ciclo #6) — hijo directo del Operator + relación N:N.
 *
 * Plant es hijo directo del Operator (FK operator_id cascadeOnDelete), mismo
 * patrón que Generator/Vehicle: extends BaseAuditableModel + BelongsToOperator +
 * HasUuid + SoftDeletes, SIN override de auditOperatorScopeId (tag = operator_id;
 * auditoría en PlantAuditingTest).
 *
 * name es NO-unique por decisión (T01-M Q6): la pregunta de negocio
 * (operator_id, name) está ABIERTA → NO se testea unicidad de name acá.
 *
 * La relación con ResidueType vive sobre el pivote PURO plant_residue_type (PK
 * compuesta, sin status): belongsToMany SIMPLE, sin wherePivot — espejo de
 * Vehicle::residueTypes().
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 *
 * En RED (modelo inexistente) Plant::create / ::factory revientan con
 * Class "App\Models\Plant" not found — causa inequívoca.
 */
class PlantTest extends TestCase
{
    use RefreshDatabase;

    private function makeOperatorId(): int
    {
        return Operator::create([
            'business_name' => 'Operador padre',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ])->id;
    }

    /** Mínimos válidos CON operator_id explícito (bare / N4). */
    private function validAttributes(array $overrides = []): array
    {
        return array_merge([
            'operator_id' => $this->makeOperatorId(),
            'name' => 'Planta Central',
            'address_street' => 'Av. Siempre Viva',
            'address_number' => '742',
            'address_city' => 'Springfield',
            'address_province' => 'Buenos Aires',
            'latitude' => -34.6037000,
            'longitude' => -58.3816000,
        ], $overrides);
    }

    /** Mínimos válidos SIN operator_id (lo controla cada test de tenancy). */
    private function tenancyAttributes(array $overrides = []): array
    {
        return array_merge([
            'name' => 'Planta Tenancy',
            'address_street' => 'Calle Falsa',
            'address_number' => '123',
            'address_city' => 'Córdoba',
            'address_province' => 'Córdoba',
            'latitude' => -31.4201000,
            'longitude' => -64.1888000,
        ], $overrides);
    }

    // === BARE ===

    #[Test]
    public function se_crea_con_atributos_validos(): void
    {
        $operatorId = $this->makeOperatorId();

        $plant = Plant::create($this->validAttributes([
            'operator_id' => $operatorId,
            'name' => 'Planta Norte',
            'address_city' => 'Rosario',
            'latitude' => -32.9468000,
            'longitude' => -60.6393000,
        ]));

        $this->assertDatabaseHas('plants', [
            'id' => $plant->id,
            'operator_id' => $operatorId,
            'name' => 'Planta Norte',
        ]);

        $fresh = Plant::find($plant->id);

        $this->assertSame($operatorId, $fresh->operator_id);
        $this->assertSame('Planta Norte', $fresh->name);
        $this->assertSame('Rosario', $fresh->address_city);
        $this->assertEquals(-32.9468, (float) $fresh->latitude);
        $this->assertEquals(-60.6393, (float) $fresh->longitude);
    }

    #[Test]
    public function active_default_true_cuando_no_se_pasa(): void
    {
        $plant = Plant::create($this->validAttributes());

        $fresh = Plant::find($plant->id);

        $this->assertTrue($fresh->active, 'active debe defaultear a true (default de la migración + cast boolean)');
    }

    #[Test]
    public function coordenadas_obligatorias(): void
    {
        // latitude/longitude son NOT NULL (REGLA-040): omitirlas debe reventar
        // en la capa DB (patrón 8). operator_id explícito para llegar al INSERT.
        $attributes = $this->validAttributes();
        unset($attributes['latitude'], $attributes['longitude']);

        $this->expectException(QueryException::class);

        Plant::create($attributes);
    }

    #[Test]
    public function soft_delete_setea_deleted_at(): void
    {
        $plant = Plant::create($this->validAttributes());

        $plant->delete();

        // SoftDeletes: la fila no se borra físicamente, se marca deleted_at.
        $this->assertSoftDeleted('plants', ['id' => $plant->id]);
        $this->assertNotNull(Plant::withTrashed()->find($plant->id)->deleted_at);
    }

    // === TENANCY (ADR-0016) ===

    #[Test]
    public function asignacion_cross_tenant_lanza_excepcion(): void
    {
        $bindeado = Operator::create(['business_name' => 'Op bindeado', 'cuit' => '30-71250001-0']);
        $otro = Operator::create(['business_name' => 'Otro operador', 'cuit' => '30-71250002-9']);
        $this->app->instance(Operator::class, $bindeado);

        $caught = false;
        try {
            Plant::create($this->tenancyAttributes(['operator_id' => $otro->id]));
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'debía tirar CrossTenantAssignmentException (explícito ≠ bindeado, N3)');
        $this->assertDatabaseCount('plants', 0);
    }

    #[Test]
    public function global_scope_filtra_por_operator_id(): void
    {
        $opA = Operator::create(['business_name' => 'Op A', 'cuit' => '30-71250010-0']);
        $opB = Operator::create(['business_name' => 'Op B', 'cuit' => '30-71250011-9']);

        // Plant de opA (operator_id auto-set N3 desde el bindeado).
        $this->app->instance(Operator::class, $opA);
        $plant = Plant::create($this->tenancyAttributes());
        $this->assertSame($opA->id, $plant->operator_id, 'operator_id debe auto-setearse desde el bindeado (N3)');

        // Bindeado opB: el global scope debe ocultar la plant de opA.
        $this->app->instance(Operator::class, $opB);
        $this->assertCount(0, Plant::all(), 'el global scope debe filtrar por el operator bindeado (opB)');

        // De vuelta opA: la plant reaparece.
        $this->app->instance(Operator::class, $opA);
        $this->assertCount(1, Plant::all(), 'con opA bindeado la plant de opA es visible');
    }

    // === RELACIÓN N:N (pivote puro plant_residue_type) ===

    #[Test]
    public function plant_residue_types_es_belongs_to_many_simple(): void
    {
        $plant = Plant::create($this->validAttributes());
        $rt1 = ResidueType::factory()->create();
        $rt2 = ResidueType::factory()->create();

        $plant->residueTypes()->attach([$rt1->id, $rt2->id]);

        $fresh = Plant::find($plant->id);
        $ids = $fresh->residueTypes->pluck('id')->all();

        // Pivote puro: devuelve TODO lo attachado, sin filtrar por status
        // (no hay columna status en el pivote).
        $this->assertCount(2, $fresh->residueTypes);
        $this->assertContains($rt1->id, $ids);
        $this->assertContains($rt2->id, $ids);
    }

    #[Test]
    public function no_se_puede_borrar_residue_type_en_uso(): void
    {
        $plant = Plant::create($this->validAttributes());
        $residueType = ResidueType::factory()->create();

        $plant->residueTypes()->attach($residueType->id);

        // restrictOnDelete en plant_residue_type.residue_type_id: borrar el
        // catálogo en uso debe fallar con FK violation (espejo de Vehicle).
        $this->expectException(QueryException::class);

        $residueType->delete();
    }
}
