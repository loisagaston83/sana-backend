<?php

namespace Tests\Feature\Models;

use App\Exceptions\CrossTenantAssignmentException;
use App\Models\Operator;
use App\Models\Vehicle;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Test del modelo Vehicle (T03 ciclo #4) — bare + multi-tenant.
 *
 * Vehicle es hijo directo del Operator (FK operator_id), mismo patrón que
 * Generator: extends BaseAuditableModel + BelongsToOperator + SoftDeletes, sin
 * override de auditOperatorScopeId (tag = operator_id). Auditoría en
 * VehicleAuditingTest. NO cubre la relación con residue_types (ciclo #5).
 *
 * Novedad de esta entidad: allowed_states es JSON → cast 'array' (primera
 * columna JSON del dominio).
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 *
 * En RED (modelo inexistente) Vehicle::create revienta con
 * Class "App\Models\Vehicle" not found — el Operator padre SÍ se crea.
 */
class VehicleTest extends TestCase
{
    use RefreshDatabase;

    private function parentOperatorId(): int
    {
        return Operator::create([
            'business_name' => 'Operador padre',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ])->id;
    }

    /** Mínimos válidos CON operator_id explícito (bare). */
    private function validAttributes(array $overrides = []): array
    {
        return array_merge([
            'operator_id' => $this->parentOperatorId(),
            'plate' => 'AB'.random_int(100, 999).'CD',
            'brand' => 'Ford',
            'model' => 'Cargo',
            'year' => 2020,
            'vehicle_type' => 'truck_medium',
            'max_capacity_kg' => 1500.50,
        ], $overrides);
    }

    /** Mínimos válidos SIN operator_id (lo controla cada test de tenancy). */
    private function tenancyAttributes(array $overrides = []): array
    {
        return array_merge([
            'plate' => 'XY'.random_int(100, 999).'ZZ',
            'brand' => 'Iveco',
            'model' => 'Tector',
            'year' => 2021,
            'vehicle_type' => 'truck_large',
            'max_capacity_kg' => 3000.00,
        ], $overrides);
    }

    // === BARE ===

    #[Test]
    public function persiste_y_hace_round_trip_de_los_campos(): void
    {
        $operatorId = $this->parentOperatorId();

        $vehicle = Vehicle::create($this->validAttributes([
            'operator_id' => $operatorId,
            'plate' => 'RT100QP',
            'brand' => 'Scania',
            'model' => 'P310',
            'year' => 2019,
            'vehicle_type' => 'truck_large',
            'max_capacity_kg' => 5000.25,
            'status' => 'in_maintenance',
            'notes' => 'una nota',
        ]));

        $this->assertDatabaseHas('vehicles', [
            'id' => $vehicle->id,
            'operator_id' => $operatorId,
            'plate' => 'RT100QP',
        ]);

        $fresh = Vehicle::find($vehicle->id);

        $this->assertSame($operatorId, $fresh->operator_id);
        $this->assertSame('RT100QP', $fresh->plate);
        $this->assertSame('Scania', $fresh->brand);
        $this->assertSame('P310', $fresh->model);
        $this->assertSame(2019, $fresh->year);
        $this->assertSame('truck_large', $fresh->vehicle_type);
        $this->assertSame('5000.25', (string) $fresh->max_capacity_kg);
        $this->assertSame('in_maintenance', $fresh->status);
        $this->assertSame('una nota', $fresh->notes);
    }

    #[Test]
    public function auto_genera_uuid_valido_cuando_no_se_pasa(): void
    {
        $vehicle = Vehicle::create($this->validAttributes());

        $this->assertNotNull($vehicle->uuid, 'uuid debe auto-generarse en el hook creating');
        $this->assertTrue(Str::isUuid($vehicle->uuid), 'uuid auto-generado debe tener formato válido');
    }

    #[Test]
    public function castea_las_fechas_regulatorias_a_fecha(): void
    {
        $vehicle = Vehicle::create($this->validAttributes([
            'caa_expires_at' => '2027-01-10',
            'insurance_expires_at' => '2026-12-31',
            'vtv_expires_at' => '2026-06-30',
        ]));

        $this->assertInstanceOf(CarbonInterface::class, $vehicle->caa_expires_at, 'caa_expires_at debe castearse a fecha');
        $this->assertInstanceOf(CarbonInterface::class, $vehicle->insurance_expires_at, 'insurance_expires_at debe castearse a fecha');
        $this->assertInstanceOf(CarbonInterface::class, $vehicle->vtv_expires_at, 'vtv_expires_at debe castearse a fecha');
        $this->assertSame('2027-01-10', $vehicle->caa_expires_at->toDateString());
    }

    #[Test]
    public function castea_allowed_states_a_array(): void
    {
        $vehicle = Vehicle::create($this->validAttributes([
            'allowed_states' => ['solid', 'liquid'],
        ]));

        $fresh = Vehicle::find($vehicle->id);

        // El cast 'array' debe devolver un ARRAY php, no el string JSON crudo.
        $this->assertIsArray($fresh->allowed_states, 'allowed_states debe castearse a array (no string JSON)');
        $this->assertEquals(['solid', 'liquid'], $fresh->allowed_states);
    }

    // === TENANCY (ADR-0016) ===

    #[Test]
    public function n3_auto_setea_operator_id_desde_el_bindeado(): void
    {
        $operator = Operator::create(['business_name' => 'Op bindeado', 'cuit' => '30-71240001-0']);
        $this->app->instance(\App\Models\Operator::class, $operator);

        $vehicle = Vehicle::create($this->tenancyAttributes());

        $this->assertSame($operator->id, $vehicle->operator_id, 'operator_id debe auto-setearse desde el bindeado (N3)');
    }

    #[Test]
    public function n3_operator_id_explicito_distinto_del_bindeado_tira_excepcion(): void
    {
        $bindeado = Operator::create(['business_name' => 'Op bindeado', 'cuit' => '30-71240002-9']);
        $otro = Operator::create(['business_name' => 'Otro operador', 'cuit' => '30-71240003-7']);
        $this->app->instance(\App\Models\Operator::class, $bindeado);

        $caught = false;
        try {
            Vehicle::create($this->tenancyAttributes(['operator_id' => $otro->id]));
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'debía tirar CrossTenantAssignmentException (explícito ≠ bindeado, N3)');
        $this->assertDatabaseCount('vehicles', 0);
    }

    #[Test]
    public function n4_sin_bindeado_ni_explicito_tira_excepcion(): void
    {
        $caught = false;
        try {
            Vehicle::create($this->tenancyAttributes());
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'debía tirar CrossTenantAssignmentException (sin bindeado ni explícito, N4)');
        $this->assertDatabaseCount('vehicles', 0);
    }
}
