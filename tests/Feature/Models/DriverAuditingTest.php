<?php

namespace Tests\Feature\Models;

use App\Models\Driver;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Auditoría del modelo Driver (T03 ciclo #7 — ADR-0015).
 *
 * Driver es HIJO del tenant: vía BaseAuditableModel usa el default
 * auditOperatorScopeId() = operator_id (SIN override, a diferencia de
 * ResidueType/Operator/User que taggean con su propio id), por lo que el tag
 * del audit es el id del operador al que pertenece.
 *
 * Setup: se bindea un Operator real y BelongsToOperator auto-setea operator_id
 * (N3 — caso de producción). El conteo se afirma consultando `audits`
 * DIRECTAMENTE con DB::table (no ->audits()): en RED, sin el trait, la relación
 * no existiría y fallaría por "method audits() not found" enmascarando la causa.
 *
 * Driver de tests = SQLite :memory:. audit.console activo en TestCase.
 */
class DriverAuditingTest extends TestCase
{
    use RefreshDatabase;

    private function createDriverUnderOperator(): Driver
    {
        // Operator dummy para desfasar los autoincrements: así el operator real
        // NO comparte id con el driver (tablas independientes arrancan en 1).
        // Sin esto, operator_id == driver->id y el assertSame del tag no podría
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

        return Driver::create([
            'user_id' => User::factory()->create()->id,
            'first_name' => 'Auditado',
            'last_name' => 'Chofer',
            'dni' => '30'.random_int(100000, 999999),
            'license_number' => 'LIC-'.random_int(1000, 9999),
            'license_class' => 'B1',
            'license_expires_at' => '2030-01-01',
            'weekly_days_off' => ['sunday'],
        ]);
    }

    #[Test]
    public function audita_al_crear(): void
    {
        $driver = $this->createDriverUnderOperator();

        $this->assertNotNull($driver->id, 'el Driver debe persistir antes de verificar la auditoría');

        $audits = DB::table('audits')
            ->where('auditable_type', Driver::class)
            ->where('auditable_id', $driver->id)
            ->get();

        $this->assertCount(1, $audits, 'crear un Driver debe generar exactamente 1 audit (trait Auditable)');
        $this->assertSame('created', $audits->first()->event, "el audit debe registrar el evento 'created'");
    }

    #[Test]
    public function audita_al_actualizar(): void
    {
        $driver = $this->createDriverUnderOperator();

        $driver->update(['first_name' => 'Renombrado']);

        $audits = DB::table('audits')
            ->where('auditable_type', Driver::class)
            ->where('auditable_id', $driver->id)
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
        $driver = $this->createDriverUnderOperator();

        // Precondición: operator_id debe diferir del id propio, si no el assert
        // de abajo no distinguiría override→id de default→operator_id.
        $this->assertNotSame(
            (int) $driver->id,
            (int) $driver->operator_id,
            'precondición del test: operator_id debe diferir del id propio'
        );

        $audit = DB::table('audits')
            ->where('auditable_type', Driver::class)
            ->where('auditable_id', $driver->id)
            ->first();

        $this->assertNotNull($audit, 'debe existir un audit para el Driver recién creado');

        // ASSERTION FUERTE: el tag debe ser EXACTAMENTE el operator_id (no el id
        // propio). Driver es HIJO del tenant y NO overridea auditOperatorScopeId()
        // — usa el default = operator_id. Si por error tuviera el override→id de
        // ResidueType/Operator, este assertSame fallaría (operator_id ≠ id).
        $this->assertSame(
            (string) $driver->operator_id,
            (string) $audit->tags,
            'el tag del audit debe ser exactamente el operator_id del Driver (scope multi-tenant, sin override)'
        );
    }
}
