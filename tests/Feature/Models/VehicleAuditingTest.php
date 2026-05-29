<?php

namespace Tests\Feature\Models;

use App\Models\Operator;
use App\Models\Vehicle;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Auditoría del modelo Vehicle (T03 ciclo #4 — ADR-0015).
 *
 * Vehicle es HIJO del tenant: vía BaseAuditableModel usa el default
 * auditOperatorScopeId() = operator_id (no override), por lo que el tag del
 * audit es el id del operador al que pertenece.
 *
 * Setup: se bindea un Operator real y el trait BelongsToOperator auto-setea
 * operator_id (N3 — caso de producción). El conteo se afirma consultando
 * `audits` DIRECTAMENTE con DB::table (no ->audits()): en RED, sin el trait,
 * la relación no existiría y fallaría por "method audits() not found"
 * enmascarando la causa real (0 rows / modelo inexistente).
 *
 * Driver de tests = SQLite :memory:. audit.console activo en TestCase.
 */
class VehicleAuditingTest extends TestCase
{
    use RefreshDatabase;

    private function createVehicleUnderOperator(): Vehicle
    {
        $operator = Operator::create([
            'business_name' => 'Operador auditoría',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ]);
        $this->app->instance(\App\Models\Operator::class, $operator);

        return Vehicle::create([
            'plate' => 'AU'.random_int(100, 999).'DT',
            'brand' => 'Mercedes',
            'model' => 'Atego',
            'year' => 2022,
            'vehicle_type' => 'truck_medium',
            'max_capacity_kg' => 2500.00,
        ]);
    }

    #[Test]
    public function genera_un_audit_created_al_crear_un_vehicle(): void
    {
        $vehicle = $this->createVehicleUnderOperator();

        $this->assertNotNull($vehicle->id, 'el Vehicle debe persistir antes de verificar la auditoría');

        $audits = DB::table('audits')
            ->where('auditable_type', Vehicle::class)
            ->where('auditable_id', $vehicle->id)
            ->get();

        $this->assertCount(1, $audits, 'crear un Vehicle debe generar exactamente 1 audit (trait Auditable)');
        $this->assertSame('created', $audits->first()->event, "el audit debe registrar el evento 'created'");
    }

    #[Test]
    public function el_audit_taggea_con_el_operator_id_del_vehicle(): void
    {
        $vehicle = $this->createVehicleUnderOperator();

        $audit = DB::table('audits')
            ->where('auditable_type', Vehicle::class)
            ->where('auditable_id', $vehicle->id)
            ->first();

        $this->assertNotNull($audit, 'debe existir un audit para el Vehicle recién creado');

        // Vehicle es hijo: el tag de scope es el operator_id, no su propio id.
        $this->assertStringContainsString(
            (string) $vehicle->operator_id,
            (string) $audit->tags,
            'tags del audit debe contener el operator_id del Vehicle (scope multi-tenant)'
        );
    }
}
