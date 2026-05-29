<?php

namespace Tests\Feature\Models;

use App\Models\Operator;
use App\Models\ResidueType;
use App\Models\Vehicle;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Test del modelo ResidueType (T03 ciclo #5) — catálogo GLOBAL + relación N:N.
 *
 * ResidueType es un catálogo GLOBAL compartido entre operadores (T01-A): NO
 * lleva operator_id, NO lleva SoftDeletes. La baja lógica es la columna
 * `active` (boolean, default true), no un deleted_at. Mismo patrón de "raíz
 * global" que Operator: extends BaseAuditableModel con override
 * auditOperatorScopeId()→id (auditoría en ResidueTypeAuditingTest).
 *
 * La relación con Vehicle vive sobre el pivote PURO vehicle_residue_type (PK
 * compuesta, sin id/operator_id/timestamps): belongsToMany SIMPLE, sin
 * wherePivot — contraste con la convención activas/all de operator_user.
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 *
 * En RED (modelo inexistente) ResidueType::create / ::factory revientan con
 * Class "App\Models\ResidueType" not found — causa inequívoca.
 */
class ResidueTypeTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Mínimos válidos. `uuid` se omite (auto-gen vía HasUuid). `code` es unique:
     * cada test que cree más de uno debe variar el code o esperar la colisión.
     */
    private function validAttributes(array $overrides = []): array
    {
        return array_merge([
            'code' => 'RT-'.random_int(100000, 999999),
            'name' => 'Residuo patológico',
            'color_code' => '#ff0000',
        ], $overrides);
    }

    /** Crea un Vehicle bajo un Operator nuevo (operator_id explícito, N4). */
    private function createVehicle(): Vehicle
    {
        $operatorId = Operator::create([
            'business_name' => 'Operador flota',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ])->id;

        return Vehicle::create([
            'operator_id' => $operatorId,
            'plate' => 'RT'.random_int(100, 999).'XX',
            'brand' => 'Ford',
            'model' => 'Cargo',
            'year' => 2020,
            'vehicle_type' => 'truck_medium',
            'max_capacity_kg' => 1500.00,
        ]);
    }

    #[Test]
    public function se_crea_con_atributos_validos(): void
    {
        $residueType = ResidueType::create($this->validAttributes([
            'code' => 'RT-PATOGENICO',
            'name' => 'Residuo patogénico',
            'description' => 'Residuos biológicos infecciosos',
            'color_code' => '#cc0000',
            'hazard_class' => 'H6.2',
        ]));

        $this->assertDatabaseHas('residue_types', [
            'id' => $residueType->id,
            'code' => 'RT-PATOGENICO',
        ]);

        $fresh = ResidueType::find($residueType->id);

        $this->assertSame('RT-PATOGENICO', $fresh->code);
        $this->assertSame('Residuo patogénico', $fresh->name);
        $this->assertSame('Residuos biológicos infecciosos', $fresh->description);
        $this->assertSame('#cc0000', $fresh->color_code);
        $this->assertSame('H6.2', $fresh->hazard_class);
    }

    #[Test]
    public function active_default_true_cuando_no_se_pasa(): void
    {
        $residueType = ResidueType::create($this->validAttributes());

        $fresh = ResidueType::find($residueType->id);

        $this->assertTrue($fresh->active, 'active debe defaultear a true (default de la migración + cast boolean)');
    }

    #[Test]
    public function baja_logica_via_active_false_no_borra_la_fila(): void
    {
        $residueType = ResidueType::create($this->validAttributes());

        $residueType->update(['active' => false]);

        // NO hay softDeletes: la fila sigue presente, solo cambia active.
        $this->assertDatabaseHas('residue_types', [
            'id' => $residueType->id,
            'active' => false,
        ]);
        $this->assertDatabaseCount('residue_types', 1);
        $this->assertNotNull(ResidueType::find($residueType->id), 'la fila no debe desaparecer (no es soft delete)');
    }

    #[Test]
    public function es_global_sin_operator_id(): void
    {
        // SIN Operator bindeado en el container: ResidueType no lleva
        // BelongsToOperator, por lo que no hay global scope de tenant que filtre.
        $this->assertFalse(
            app()->bound(Operator::class),
            'precondición: no debe haber Operator bindeado'
        );

        $residueType = ResidueType::create($this->validAttributes());

        // Se recupera sin contexto de operador (contraste con BelongsToOperator).
        $this->assertNotNull(ResidueType::find($residueType->id), 'el catálogo global se recupera sin operador bindeado');
        $this->assertArrayNotHasKey(
            'operator_id',
            $residueType->getAttributes(),
            'ResidueType es global: no debe tener atributo operator_id'
        );
    }

    #[Test]
    public function code_es_unico(): void
    {
        ResidueType::create($this->validAttributes(['code' => 'RT-DUP']));

        $this->expectException(QueryException::class);

        ResidueType::create($this->validAttributes(['code' => 'RT-DUP']));
    }

    #[Test]
    public function vehicle_residue_types_es_belongs_to_many_simple(): void
    {
        $vehicle = $this->createVehicle();
        $rt1 = ResidueType::create($this->validAttributes(['code' => 'RT-A1']));
        $rt2 = ResidueType::create($this->validAttributes(['code' => 'RT-A2']));

        $vehicle->residueTypes()->attach([$rt1->id, $rt2->id]);

        $fresh = Vehicle::find($vehicle->id);
        $ids = $fresh->residueTypes->pluck('id')->all();

        // Pivote puro: la relación devuelve TODO lo attachado, sin filtrar por
        // status (no hay columna status en el pivote).
        $this->assertCount(2, $fresh->residueTypes);
        $this->assertContains($rt1->id, $ids);
        $this->assertContains($rt2->id, $ids);
    }

    #[Test]
    public function no_se_puede_borrar_residue_type_en_uso(): void
    {
        $vehicle = $this->createVehicle();
        $residueType = ResidueType::create($this->validAttributes());

        $vehicle->residueTypes()->attach($residueType->id);

        // restrictOnDelete en vehicle_residue_type.residue_type_id: borrar el
        // catálogo en uso debe fallar con FK violation.
        $this->expectException(QueryException::class);

        $residueType->delete();
    }
}
