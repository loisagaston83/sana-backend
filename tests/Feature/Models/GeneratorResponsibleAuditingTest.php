<?php

namespace Tests\Feature\Models;

use App\Models\Generator;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Auditoría del modelo GeneratorResponsible (T03 — ADR-0015).
 *
 * Entidad TRANSITIVA (hija de GeneratorSucursal, operator_id denormalizado):
 * vía BaseAuditableModel usa el default auditOperatorScopeId() = operator_id
 * (SIN override). El operator_id lo hereda de la Sucursal padre (N4-padre).
 *
 * El conteo se afirma consultando `audits` DIRECTAMENTE con DB::table (no
 * ->audits()): en RED, sin el trait, la relación no existiría y fallaría por
 * "method audits() not found" enmascarando la causa.
 *
 * Driver de tests = SQLite :memory:. audit.console activo en TestCase.
 */
class GeneratorResponsibleAuditingTest extends TestCase
{
    use RefreshDatabase;

    private function createResponsibleUnderOperator(): GeneratorResponsible
    {
        // Operator dummy para desfasar los autoincrements: así el operator_id
        // (heredado del padre) NO comparte valor con el id propio del responsible.
        // Sin esto, operator_id == responsible->id y el assertSame del tag no podría
        // distinguir "tag = operator_id" de "tag = id propio" → falso oráculo.
        Operator::create([
            'business_name' => 'Operador dummy (offset id)',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ]);

        $operatorId = Operator::create([
            'business_name' => 'Operador auditoría',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ])->id;

        $generator = Generator::create([
            'operator_id' => $operatorId,
            'business_name' => 'Generador padre',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
            'category' => 'hospital',
            'size' => 'medium',
            'sector' => 'private',
        ]);

        $sucursal = GeneratorSucursal::create([
            'generator_id' => $generator->id,
            'alias' => 'Sede auditada',
            'address_street' => 'Av. Central',
            'address_number' => '100',
            'address_city' => 'La Plata',
            'address_province' => 'Buenos Aires',
            'address_postal_code' => 'B1900',
            'latitude' => -34.9214000,
            'longitude' => -57.9544000,
            'jurisdiction' => 'baires_provincia',
        ]);

        // operator_id heredado de la Sucursal padre (N4-padre), sin bindear ni explícito.
        return GeneratorResponsible::create([
            'sucursal_id' => $sucursal->id,
            'name' => 'Responsable auditado',
            'dni' => '30'.random_int(100000, 999999),
        ]);
    }

    #[Test]
    public function audita_al_crear(): void
    {
        $responsible = $this->createResponsibleUnderOperator();

        $this->assertNotNull($responsible->id, 'el responsible debe persistir antes de verificar la auditoría');

        $audits = DB::table('audits')
            ->where('auditable_type', GeneratorResponsible::class)
            ->where('auditable_id', $responsible->id)
            ->get();

        $this->assertCount(1, $audits, 'crear un responsible debe generar exactamente 1 audit (trait Auditable)');
        $this->assertSame('created', $audits->first()->event, "el audit debe registrar el evento 'created'");
    }

    #[Test]
    public function audita_al_actualizar(): void
    {
        $responsible = $this->createResponsibleUnderOperator();

        $responsible->update(['name' => 'Responsable renombrado']);

        $audits = DB::table('audits')
            ->where('auditable_type', GeneratorResponsible::class)
            ->where('auditable_id', $responsible->id)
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
        $responsible = $this->createResponsibleUnderOperator();

        // Precondición: operator_id debe diferir del id propio, si no el assert
        // de abajo no distinguiría override→id de default→operator_id.
        $this->assertNotSame(
            (int) $responsible->id,
            (int) $responsible->operator_id,
            'precondición del test: operator_id debe diferir del id propio'
        );

        $audit = DB::table('audits')
            ->where('auditable_type', GeneratorResponsible::class)
            ->where('auditable_id', $responsible->id)
            ->first();

        $this->assertNotNull($audit, 'debe existir un audit para el responsible recién creado');

        // ASSERTION FUERTE: el tag debe ser EXACTAMENTE el operator_id (heredado del
        // padre), no el id propio. GeneratorResponsible NO overridea
        // auditOperatorScopeId() — usa el default = operator_id.
        $this->assertSame(
            (string) $responsible->operator_id,
            (string) $audit->tags,
            'el tag del audit debe ser exactamente el operator_id del responsible (scope multi-tenant, sin override)'
        );
    }
}
