<?php

namespace Tests\Feature\Models;

use App\Exceptions\CrossTenantAssignmentException;
use App\Models\Driver;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Test del modelo Driver (T03 ciclo #7) — hijo directo del Operator + 1:N User.
 *
 * Driver es hijo directo del Operator (FK operator_id cascadeOnDelete), mismo
 * patrón que Generator/Vehicle/Plant: extends BaseAuditableModel +
 * BelongsToOperator + HasUuid + SoftDeletes, SIN override de
 * auditOperatorScopeId (tag = operator_id; auditoría en DriverAuditingTest).
 *
 * Vínculo con User: 1:N global / 1:1 por operador (ADR-0014 / REGLA-037 modelo
 * B). El unique compuesto (operator_id, user_id) lo garantiza a nivel DB
 * (patrón 13). La lógica de dominio "ya es chofer del operador activo"
 * (UserAlreadyDriverException) es capa superior, NO se testea acá.
 *
 * weekly_days_off es la primera columna json NOT NULL del proyecto (cast
 * 'array'); a diferencia de Vehicle.allowed_states que era nullable.
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 *
 * En RED (modelo inexistente) Driver::create revienta con
 * Class "App\Models\Driver" not found — causa inequívoca.
 */
class DriverTest extends TestCase
{
    use RefreshDatabase;

    private function makeOperatorId(): int
    {
        return Operator::create([
            'business_name' => 'Operador padre',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ])->id;
    }

    private function makeUserId(): int
    {
        return User::factory()->create()->id;
    }

    /** Mínimos válidos CON operator_id + user_id explícitos (bare / N4). */
    private function validAttributes(array $overrides = []): array
    {
        return array_merge([
            'operator_id' => $this->makeOperatorId(),
            'user_id' => $this->makeUserId(),
            'first_name' => 'Juan',
            'last_name' => 'Pérez',
            'dni' => '30'.random_int(100000, 999999),
            'license_number' => 'LIC-'.random_int(1000, 9999),
            'license_class' => 'B1',
            'license_expires_at' => '2030-01-01',
            'weekly_days_off' => ['sunday'],
        ], $overrides);
    }

    /** Mínimos válidos SIN operator_id (lo controla cada test de tenancy). */
    private function tenancyAttributes(array $overrides = []): array
    {
        return array_merge([
            'user_id' => $this->makeUserId(),
            'first_name' => 'Ana',
            'last_name' => 'García',
            'dni' => '28'.random_int(100000, 999999),
            'license_number' => 'LIC-'.random_int(1000, 9999),
            'license_class' => 'C',
            'license_expires_at' => '2029-06-30',
            'weekly_days_off' => ['saturday', 'sunday'],
        ], $overrides);
    }

    // === BARE ===

    #[Test]
    public function se_crea_con_atributos_validos(): void
    {
        $operatorId = $this->makeOperatorId();
        $userId = $this->makeUserId();

        $driver = Driver::create($this->validAttributes([
            'operator_id' => $operatorId,
            'user_id' => $userId,
            'first_name' => 'Carlos',
            'last_name' => 'Gómez',
            'dni' => '27888777',
            'license_class' => 'D2',
            'weekly_days_off' => ['monday', 'tuesday'],
            'status' => 'on_leave',
            'notes' => 'una nota',
        ]));

        $this->assertDatabaseHas('drivers', [
            'id' => $driver->id,
            'operator_id' => $operatorId,
            'user_id' => $userId,
            'dni' => '27888777',
        ]);

        $fresh = Driver::find($driver->id);

        $this->assertSame($operatorId, $fresh->operator_id);
        $this->assertSame($userId, $fresh->user_id);
        $this->assertSame('Carlos', $fresh->first_name);
        $this->assertSame('Gómez', $fresh->last_name);
        $this->assertSame('D2', $fresh->license_class);
        $this->assertSame('on_leave', $fresh->status);
        $this->assertSame('una nota', $fresh->notes);
        $this->assertSame(['monday', 'tuesday'], $fresh->weekly_days_off);
    }

    #[Test]
    public function weekly_days_off_se_castea_a_array(): void
    {
        $driver = Driver::create($this->validAttributes([
            'weekly_days_off' => ['wednesday', 'friday'],
        ]));

        $fresh = Driver::find($driver->id);

        // El cast 'array' debe devolver un ARRAY php, no el string JSON crudo.
        $this->assertIsArray($fresh->weekly_days_off, 'weekly_days_off debe castearse a array (no string JSON)');
        $this->assertEquals(['wednesday', 'friday'], $fresh->weekly_days_off);
    }

    #[Test]
    public function weekly_days_off_obligatorio(): void
    {
        // weekly_days_off es json NOT NULL (primera del proyecto): omitirlo debe
        // reventar en la capa DB. operator_id + user_id explícitos para llegar al INSERT.
        $attributes = $this->validAttributes();
        unset($attributes['weekly_days_off']);

        $this->expectException(QueryException::class);

        Driver::create($attributes);
    }

    #[Test]
    public function status_default_active_cuando_no_se_pasa(): void
    {
        $driver = Driver::create($this->validAttributes());

        $fresh = Driver::find($driver->id);

        $this->assertSame('active', $fresh->status, 'status debe defaultear a active (default de la migración)');
    }

    #[Test]
    public function soft_delete_setea_deleted_at(): void
    {
        $driver = Driver::create($this->validAttributes());

        $driver->delete();

        // SoftDeletes: la fila no se borra físicamente, se marca deleted_at.
        $this->assertSoftDeleted('drivers', ['id' => $driver->id]);
        $this->assertNotNull(Driver::withTrashed()->find($driver->id)->deleted_at);
    }

    // === TENANCY (ADR-0016) ===

    #[Test]
    public function asignacion_cross_tenant_lanza_excepcion(): void
    {
        $bindeado = Operator::create(['business_name' => 'Op bindeado', 'cuit' => '30-71260001-0']);
        $otro = Operator::create(['business_name' => 'Otro operador', 'cuit' => '30-71260002-9']);
        $this->app->instance(Operator::class, $bindeado);

        $caught = false;
        try {
            Driver::create($this->tenancyAttributes(['operator_id' => $otro->id]));
        } catch (CrossTenantAssignmentException $e) {
            $caught = true;
        }

        $this->assertTrue($caught, 'debía tirar CrossTenantAssignmentException (explícito ≠ bindeado, N3)');
        $this->assertDatabaseCount('drivers', 0);
    }

    #[Test]
    public function global_scope_filtra_por_operator_id(): void
    {
        $opA = Operator::create(['business_name' => 'Op A', 'cuit' => '30-71260010-0']);
        $opB = Operator::create(['business_name' => 'Op B', 'cuit' => '30-71260011-9']);

        // Driver de opA (operator_id auto-set N3 desde el bindeado).
        $this->app->instance(Operator::class, $opA);
        $driver = Driver::create($this->tenancyAttributes());
        $this->assertSame($opA->id, $driver->operator_id, 'operator_id debe auto-setearse desde el bindeado (N3)');

        // Bindeado opB: el global scope debe ocultar el driver de opA.
        $this->app->instance(Operator::class, $opB);
        $this->assertCount(0, Driver::all(), 'el global scope debe filtrar por el operator bindeado (opB)');

        // De vuelta opA: el driver reaparece.
        $this->app->instance(Operator::class, $opA);
        $this->assertCount(1, Driver::all(), 'con opA bindeado el driver de opA es visible');
    }

    // === RELACIÓN 1:N CON USER (ADR-0014) ===

    #[Test]
    public function user_es_belongs_to(): void
    {
        $userId = $this->makeUserId();

        $driver = Driver::create($this->validAttributes(['user_id' => $userId]));

        $this->assertInstanceOf(User::class, $driver->user, 'Driver::user() debe devolver un User (belongsTo)');
        $this->assertSame($userId, $driver->user->id, 'Driver::user() debe devolver el User vinculado');
    }

    #[Test]
    public function unique_operator_user_within_scope(): void
    {
        // IDs reales y controlados: dos operators distintos creados explícitamente
        // y un único user. Así (a) y (b) prueban la semántica 1:N de verdad.
        $operatorA = $this->makeOperatorId();
        $operatorB = $this->makeOperatorId();
        $userId = $this->makeUserId();

        $this->assertNotSame($operatorA, $operatorB, 'precondición: los dos operators deben ser distintos');

        // Primera inserción en operatorA: OK.
        $driverA = Driver::create($this->validAttributes(['operator_id' => $operatorA, 'user_id' => $userId]));
        $this->assertNotNull($driverA->id);

        // (b) MISMO user, operador DISTINTO → PERMITIDO (1:N, ADR-0014: la misma
        // persona es chofer en N operadores). Se afirma ANTES del expectException
        // para que un fallo de (b) no sea tragado como la excepción esperada.
        $driverB = Driver::create($this->validAttributes(['operator_id' => $operatorB, 'user_id' => $userId]));
        $this->assertNotNull($driverB->id, '(b) mismo user en operador DISTINTO debe permitirse (1:N)');
        $this->assertSame($operatorB, $driverB->operator_id);
        $this->assertSame($userId, $driverB->user_id);

        // (a) MISMO operator + MISMO user → viola el unique compuesto (patrón 13).
        $this->expectException(QueryException::class);
        Driver::create($this->validAttributes(['operator_id' => $operatorA, 'user_id' => $userId]));
    }
}
