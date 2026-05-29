<?php

namespace Tests\Feature\Models;

use App\Exceptions\CrossTenantAssignmentException;
use App\Models\Generator;
use App\Models\Operator;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Test del modelo Generator en su forma "bare" (T03 ciclo #2a).
 *
 * Cubre SOLO el comportamiento del modelo sobre la tabla `generators`:
 * persistencia + round-trip (incl. operator_id explícito y los enums como
 * string), auto-gen de uuid, casts de fechas (caa_*, status_changed_at) y
 * SoftDeletes. NO cubre multi-tenant (BelongsToOperator → ciclo #2b) ni
 * auditoría (Auditable → ciclo #2c) ni transición de estado (deuda).
 *
 * En 2a el modelo NO lleva BelongsToOperator: operator_id se pasa EXPLÍCITO
 * en el create (la FK de la migración lo exige), tomando el id de un Operator
 * padre creado antes.
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 *
 * En RED (modelo inexistente) Generator::create revienta con
 * Class "App\Models\Generator" not found — el Operator padre SÍ se crea.
 */
class GeneratorTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Crea un Operator padre y devuelve su id, para satisfacer la FK
     * generators.operator_id.
     */
    private function parentOperatorId(): int
    {
        return Operator::create([
            'business_name' => 'Operador padre',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ])->id;
    }

    /**
     * Datos mínimos válidos. `uuid` se omite a propósito para ejercitar el
     * auto-gen del hook creating. Los 3 enums NOT NULL van con valores válidos.
     */
    private function validAttributes(array $overrides = []): array
    {
        return array_merge([
            'operator_id' => $this->parentOperatorId(),
            'business_name' => 'Generador de prueba',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
            'category' => 'hospital',
            'size' => 'medium',
            'sector' => 'private',
        ], $overrides);
    }

    #[Test]
    public function persiste_y_hace_round_trip_de_los_campos(): void
    {
        $operatorId = $this->parentOperatorId();

        $generator = Generator::create($this->validAttributes([
            'operator_id' => $operatorId,
            'cuit' => '30-71200001-0',
            'category' => 'lab',
            'size' => 'large',
            'sector' => 'public',
            'opds_registration' => 'OPDS-123',
            'municipal_license' => 'MUN-9',
            'sisa_code' => 'SISA-7',
            'caa_number' => 'CAA-G-1',
            'status' => 'active',
            'status_reason' => 'habilitado por test',
            'notes' => 'una nota',
        ]));

        $this->assertDatabaseHas('generators', [
            'id' => $generator->id,
            'operator_id' => $operatorId,
            'cuit' => '30-71200001-0',
        ]);

        $fresh = Generator::find($generator->id);

        $this->assertSame($operatorId, $fresh->operator_id);
        $this->assertSame('Generador de prueba', $fresh->business_name);
        $this->assertSame('30-71200001-0', $fresh->cuit);
        $this->assertSame('lab', $fresh->category);
        $this->assertSame('large', $fresh->size);
        $this->assertSame('public', $fresh->sector);
        $this->assertSame('OPDS-123', $fresh->opds_registration);
        $this->assertSame('MUN-9', $fresh->municipal_license);
        $this->assertSame('SISA-7', $fresh->sisa_code);
        $this->assertSame('CAA-G-1', $fresh->caa_number);
        $this->assertSame('active', $fresh->status);
        $this->assertSame('habilitado por test', $fresh->status_reason);
        $this->assertSame('una nota', $fresh->notes);
    }

    #[Test]
    public function auto_genera_uuid_valido_cuando_no_se_pasa(): void
    {
        $generator = Generator::create($this->validAttributes([
            'cuit' => '30-71200002-9',
        ]));

        $this->assertNotNull($generator->uuid, 'uuid debe auto-generarse en el hook creating');
        $this->assertTrue(
            Str::isUuid($generator->uuid),
            'uuid auto-generado debe tener formato uuid válido'
        );
    }

    #[Test]
    public function castea_las_fechas_caa_a_fecha(): void
    {
        $generator = Generator::create($this->validAttributes([
            'cuit' => '30-71200003-7',
            'caa_issued_at' => '2026-01-10',
            'caa_expires_at' => '2027-01-10',
        ]));

        $this->assertInstanceOf(
            CarbonInterface::class,
            $generator->caa_issued_at,
            'caa_issued_at debe castearse a fecha, no string'
        );
        $this->assertInstanceOf(
            CarbonInterface::class,
            $generator->caa_expires_at,
            'caa_expires_at debe castearse a fecha, no string'
        );
        $this->assertSame('2026-01-10', $generator->caa_issued_at->toDateString());
        $this->assertSame('2027-01-10', $generator->caa_expires_at->toDateString());
    }

    #[Test]
    public function castea_status_changed_at_a_datetime(): void
    {
        $generator = Generator::create($this->validAttributes([
            'cuit' => '30-71200004-5',
            'status_changed_at' => '2026-05-29 14:30:00',
        ]));

        $this->assertInstanceOf(
            CarbonInterface::class,
            $generator->status_changed_at,
            'status_changed_at debe castearse a datetime, no string'
        );
        $this->assertSame('2026-05-29 14:30:00', $generator->status_changed_at->format('Y-m-d H:i:s'));
    }

    // ========================================================================
    // ADR-0016 — multi-tenant (BelongsToOperator) ciclo #2b.
    //
    // Tests sobre el Generator REAL (no el dummy del trait). En RED el trait
    // NO está aplicado a Generator todavía. El operator_id que se use (bindeado
    // o explícito) corresponde SIEMPRE a un Operator persistido, para que un
    // eventual fallo sea por la lógica del trait y no por la FK.
    // ========================================================================

    /**
     * Atributos válidos de Generator SIN operator_id (lo controla cada test de
     * tenancy). Sin uuid (auto-gen) y con los 3 enums NOT NULL.
     */
    private function tenancyAttributes(array $overrides = []): array
    {
        return array_merge([
            'business_name' => 'Generador tenancy',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
            'category' => 'hospital',
            'size' => 'medium',
            'sector' => 'private',
        ], $overrides);
    }

    #[Test]
    public function n3_auto_setea_operator_id_desde_el_bindeado(): void
    {
        $operator = Operator::create(['business_name' => 'Op bindeado', 'cuit' => '30-71210001-0']);
        $this->app->instance(\App\Models\Operator::class, $operator);

        $generator = Generator::create($this->tenancyAttributes(['cuit' => '30-71210002-9']));

        $this->assertSame($operator->id, $generator->operator_id, 'operator_id debe auto-setearse desde el Operator bindeado (N3)');
    }

    #[Test]
    public function n3_operator_id_explicito_distinto_del_bindeado_tira_excepcion(): void
    {
        $bindeado = Operator::create(['business_name' => 'Op bindeado', 'cuit' => '30-71210003-7']);
        $otro = Operator::create(['business_name' => 'Otro operador', 'cuit' => '30-71210004-5']);
        $this->app->instance(\App\Models\Operator::class, $bindeado);

        // El catch captura SOLO CrossTenantAssignmentException. Si saltara otra
        // (p. ej. QueryException de FK) NO se captura → el test falla con esa
        // excepción no manejada, evidenciando que el guardrail no actuó.
        $caught = false;
        try {
            Generator::create($this->tenancyAttributes([
                'cuit' => '30-71210005-3',
                'operator_id' => $otro->id,
            ]));
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'debía tirar CrossTenantAssignmentException (explícito ≠ bindeado, N3)');
        // El guardrail actúa en creating, ANTES del INSERT: no debe quedar row.
        $this->assertDatabaseCount('generators', 0);
    }

    #[Test]
    public function n4_respeta_operator_id_explicito_sin_bindeado(): void
    {
        $operator = Operator::create(['business_name' => 'Op explícito', 'cuit' => '30-71210006-1']);

        $generator = Generator::create($this->tenancyAttributes([
            'cuit' => '30-71210007-0',
            'operator_id' => $operator->id,
        ]));

        $this->assertSame($operator->id, $generator->operator_id, 'sin bindeado, el operator_id explícito debe respetarse (N4)');
    }

    #[Test]
    public function n4_sin_bindeado_ni_explicito_tira_excepcion(): void
    {
        // El catch captura SOLO CrossTenantAssignmentException. En RED (sin
        // trait) salta QueryException de FK NOT NULL, que NO se captura → el
        // test falla con esa excepción no manejada. En GREEN el trait tira la
        // excepción correcta en creating, antes del INSERT.
        $caught = false;
        try {
            Generator::create($this->tenancyAttributes(['cuit' => '30-71210008-8']));
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'debía tirar CrossTenantAssignmentException (sin bindeado ni explícito, N4)');
        $this->assertDatabaseCount('generators', 0);
    }
}
