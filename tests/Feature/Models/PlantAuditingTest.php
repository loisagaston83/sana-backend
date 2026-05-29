<?php

namespace Tests\Feature\Models;

use App\Models\Operator;
use App\Models\Plant;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Auditoría del modelo Plant (T03 ciclo #6 — ADR-0015 / REGLA-029).
 *
 * Plant es HIJO del tenant: vía BaseAuditableModel usa el default
 * auditOperatorScopeId() = operator_id (SIN override, a diferencia de
 * ResidueType/Operator que taggean con su propio id), por lo que el tag del
 * audit es el id del operador al que pertenece.
 *
 * Setup: se bindea un Operator real y BelongsToOperator auto-setea operator_id
 * (N3 — caso de producción). El conteo se afirma consultando `audits`
 * DIRECTAMENTE con DB::table (no ->audits()): en RED, sin el trait, la relación
 * no existiría y fallaría por "method audits() not found" enmascarando la causa.
 *
 * Driver de tests = SQLite :memory:. audit.console activo en TestCase.
 */
class PlantAuditingTest extends TestCase
{
    use RefreshDatabase;

    private function createPlantUnderOperator(): Plant
    {
        // Operator dummy para desfasar los autoincrements: así el operator real
        // NO comparte id con la plant (tablas independientes arrancan ambas en 1).
        // Sin esto, operator_id == plant->id y el assertSame del tag no podría
        // distinguir "tag = operator_id" de "tag = id propio" → falso oráculo.
        Operator::create([
            'business_name' => 'Operador dummy (offset id)',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ]);

        $operator = Operator::create([
            'business_name' => 'Operador auditoría',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ]);
        $this->app->instance(Operator::class, $operator);

        return Plant::create([
            'name' => 'Planta auditada',
            'address_street' => 'Av. Central',
            'address_number' => '100',
            'address_city' => 'La Plata',
            'address_province' => 'Buenos Aires',
            'latitude' => -34.9214000,
            'longitude' => -57.9544000,
        ]);
    }

    #[Test]
    public function audita_al_crear(): void
    {
        $plant = $this->createPlantUnderOperator();

        $this->assertNotNull($plant->id, 'la Plant debe persistir antes de verificar la auditoría');

        $audits = DB::table('audits')
            ->where('auditable_type', Plant::class)
            ->where('auditable_id', $plant->id)
            ->get();

        $this->assertCount(1, $audits, 'crear una Plant debe generar exactamente 1 audit (trait Auditable)');
        $this->assertSame('created', $audits->first()->event, "el audit debe registrar el evento 'created'");
    }

    #[Test]
    public function audita_al_actualizar(): void
    {
        $plant = $this->createPlantUnderOperator();

        $plant->update(['name' => 'Planta renombrada']);

        $audits = DB::table('audits')
            ->where('auditable_type', Plant::class)
            ->where('auditable_id', $plant->id)
            ->get();

        $this->assertCount(2, $audits, 'crear + actualizar debe generar 2 audits');
        $this->assertTrue(
            $audits->contains('event', 'updated'),
            'debe existir un audit con evento updated'
        );
    }

    #[Test]
    public function tag_de_auditoria_es_operator_id(): void
    {
        $plant = $this->createPlantUnderOperator();

        // Precondición: operator_id debe diferir del id propio, si no el assert
        // de abajo no distinguiría override→id de default→operator_id.
        $this->assertNotSame(
            (int) $plant->id,
            (int) $plant->operator_id,
            'precondición del test: operator_id debe diferir del id propio'
        );

        $audit = DB::table('audits')
            ->where('auditable_type', Plant::class)
            ->where('auditable_id', $plant->id)
            ->first();

        $this->assertNotNull($audit, 'debe existir un audit para la Plant recién creada');

        // ASSERTION FUERTE: el tag debe ser EXACTAMENTE el operator_id (no el id
        // propio). Plant es HIJO del tenant y NO overridea auditOperatorScopeId()
        // — usa el default = operator_id. Si por error tuviera el override→id de
        // ResidueType/Operator, este assertSame fallaría (operator_id ≠ id).
        $this->assertSame(
            (string) $plant->operator_id,
            (string) $audit->tags,
            'el tag del audit debe ser exactamente el operator_id de la Plant (scope multi-tenant, sin override)'
        );
    }
}
