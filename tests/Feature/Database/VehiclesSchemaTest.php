<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Schema test de `vehicles` (T01-K, tabla #10 del orden FK).
 *
 * Primera tabla del bounded context "Transporte". Cuelga DIRECTAMENTE
 * del operator (no es cadena transitiva como sucursales/responsibles),
 * por lo que el patrón Gate 1 acá es SIMPLE: operator_id es la única
 * FK al tenant, no hay denormalización ni invariante cross-tabla.
 *
 * Trae 2 novedades respecto a T01-H (generators):
 *  1. Primera tabla con DOS enums en la misma definición (vehicle_type
 *     y status). vehicle_type SIN default (patrón 8: insert obligatorio);
 *     status CON default 'active' (patrón 5.5, paridad con generators
 *     status default 'prospect').
 *  2. Primera columna json nullable explícita (allowed_states). Antecedente
 *     no-nullable previo: generator_sucursales.business_hours (T01-I).
 *
 * Decisiones aprobadas en gate humano (T01-K PASO 6):
 *  - operator_id: FK directa a operators, cascadeOnDelete (Gate 1 simple,
 *    paridad T01-H).
 *  - plate unique scopeada por operator (patrón 13 reutilizado): no es
 *    global como cuit/dni de generators. Una misma patente puede existir
 *    en operadores distintos.
 *  - SoftDeletes: sí (REGLA-031), molde generators/sucursales — no
 *    responsibles. `status='retired'` y `deleted_at` son ortogonales
 *    (retiro operativo vs baja administrativa).
 *  - status enum default 'active': resuelve la ambigüedad del response
 *    POST en contracts/fleet.md L91 (que muestra `status:"active"` sin
 *    que el create lo envíe). Patrón 5.5.
 *  - vehicle_type enum sin default (patrón 8): el tipo es propiedad
 *    intrínseca, no hay valor inicial razonable.
 *  - allowed_states json nullable: tasks.md L209 lo pide explícito;
 *    data-model.md L362 no lo califica pero el contract POST lo marca
 *    optional. Conservador: nullable.
 *  - Solo idx_vehicles_operator_plate UNIQUE compuesto. NO idx_vehicles_
 *    operator simple — cubierto por leftmost-prefix del compuesto
 *    (patrón 12 — divergencia deliberada vs tasks.md L216 +
 *    data-model.md L557). Mismo análisis que en T01-J para
 *    idx_responsibles_sucursal.
 *
 * Driver de tests = SQLite :memory:. Las assertions de set de enum son
 * MySQL-only (SQLite no enforza enum por type affinity) y se skippean.
 * NOT NULL, UNIQUE, defaults y FK se enforzan en SQLite con
 * foreign_keys=ON.
 */
class VehiclesSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'vehicles';

    private function foreignKeyEnforcementActive(): bool
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return true;
        }

        return (bool) DB::selectOne('PRAGMA foreign_keys')->foreign_keys;
    }

    private function makeOperator(string $cuit = '30-99999999-1'): int
    {
        return DB::table('operators')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'business_name' => 'Test Operator',
            'cuit' => $cuit,
            'default_timezone' => 'America/Argentina/Buenos_Aires',
            'default_currency' => 'ARS',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function validVehicleRow(int $operatorId, ?string $uuid = null, string $plate = 'AB123CD'): array
    {
        return [
            'uuid' => $uuid ?? (string) Str::uuid(),
            'operator_id' => $operatorId,
            'plate' => $plate,
            'brand' => 'Toyota',
            'model' => 'Hilux',
            'year' => 2020,
            'vehicle_type' => 'pickup',
            'max_capacity_kg' => 1000.00,
            'allowed_states' => null,    // json nullable
            'caa_number' => null,
            'caa_expires_at' => null,
            'insurance_expires_at' => null,
            'vtv_expires_at' => null,
            'status' => 'active',
            'notes' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    // ========================================================================
    // CAPA 1 — Estructura: columnas presentes
    // ========================================================================

    #[Test]
    public function test_table_has_expected_columns(): void
    {
        // 19 columnas físicas: 16 nominales + created_at + updated_at +
        // deleted_at. Precondición de tabla para que el RED sea claro.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'vehicles debe existir como tabla'
        );

        $this->assertTrue(
            Schema::hasColumns(self::TABLE, [
                'id', 'uuid', 'operator_id', 'plate', 'brand', 'model', 'year',
                'vehicle_type', 'max_capacity_kg', 'allowed_states',
                'caa_number', 'caa_expires_at', 'insurance_expires_at', 'vtv_expires_at',
                'status', 'notes',
                'created_at', 'updated_at', 'deleted_at',
            ]),
            'faltan columnas esperadas en vehicles'
        );
    }

    #[Test]
    public function test_uuid_is_unique(): void
    {
        $opId = $this->makeOperator();
        $uuid = (string) Str::uuid();

        // Baseline fuera del try: en RED falla acá por tabla inexistente.
        DB::table(self::TABLE)->insert($this->validVehicleRow($opId, $uuid, 'AB100AA'));

        $threw = false;
        try {
            // Mismo uuid, distinta plate — la única violación posible es uuid.
            DB::table(self::TABLE)->insert($this->validVehicleRow($opId, $uuid, 'AB200BB'));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'uuid debe ser unique');
    }

    // ========================================================================
    // CAPA 2 — NOT NULL cross-driver (patrón 8)
    // ========================================================================

    #[Test]
    public function test_plate_is_not_nullable(): void
    {
        $opId = $this->makeOperator();

        // Baseline válida fuera del try.
        DB::table(self::TABLE)->insert($this->validVehicleRow($opId, null, 'AB100AA'));

        $row = $this->validVehicleRow($opId, null, 'AB200BB');
        unset($row['plate']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'plate es NOT NULL — insert sin plate debe fallar');
    }

    #[Test]
    public function test_vehicle_type_is_not_nullable(): void
    {
        $opId = $this->makeOperator();

        DB::table(self::TABLE)->insert($this->validVehicleRow($opId, null, 'AB100AA'));

        $row = $this->validVehicleRow($opId, null, 'AB200BB');
        unset($row['vehicle_type']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        // patrón 8: enum sin default → insert sin valor debe fallar tanto
        // en SQLite (por NOT NULL) como en MySQL.
        $this->assertTrue($threw, 'vehicle_type es NOT NULL sin default — insert sin valor debe fallar');
    }

    #[Test]
    public function test_max_capacity_kg_is_not_nullable(): void
    {
        $opId = $this->makeOperator();

        DB::table(self::TABLE)->insert($this->validVehicleRow($opId, null, 'AB100AA'));

        $row = $this->validVehicleRow($opId, null, 'AB200BB');
        unset($row['max_capacity_kg']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'max_capacity_kg es NOT NULL — insert sin valor debe fallar');
    }

    // ========================================================================
    // CAPA 3 — Enums (vehicle_type sin default, status con default 'active')
    // ========================================================================

    #[Test]
    public function test_vehicle_type_rejects_invalid_value_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('La restricción del set de enum solo la aplica MySQL.');
        }

        $opId = $this->makeOperator();

        // Baseline válida fuera del try.
        DB::table(self::TABLE)->insert($this->validVehicleRow($opId, null, 'AB100AA'));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert(array_merge(
                $this->validVehicleRow($opId, null, 'AB200BB'),
                ['vehicle_type' => 'tanque_lunar']
            ));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'vehicle_type debe rechazar valores fuera del set (pickup, truck_small, truck_medium, truck_large)'
        );
    }

    #[Test]
    public function test_status_defaults_to_active(): void
    {
        $opId = $this->makeOperator();

        $row = $this->validVehicleRow($opId, null, 'AB100AA');
        $uuid = $row['uuid'];
        unset($row['status']);  // omitir status para verificar default DB

        DB::table(self::TABLE)->insert($row);

        $inserted = DB::table(self::TABLE)->where('uuid', $uuid)->first();
        $this->assertNotNull($inserted);
        $this->assertSame(
            'active',
            $inserted->status,
            'status debe defaultear a active (patrón 5.5, resuelve ambigüedad de contracts/fleet.md L91)'
        );
    }

    #[Test]
    public function test_status_rejects_invalid_value_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('La restricción del set de enum solo la aplica MySQL.');
        }

        $opId = $this->makeOperator();
        DB::table(self::TABLE)->insert($this->validVehicleRow($opId, null, 'AB100AA'));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert(array_merge(
                $this->validVehicleRow($opId, null, 'AB200BB'),
                ['status' => 'wormhole']
            ));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'status debe rechazar valores fuera del set (active, in_maintenance, retired)'
        );
    }

    // ========================================================================
    // CAPA 4 — Patrón 13: unique compuesto (operator_id, plate)
    // ========================================================================

    #[Test]
    public function test_plate_unique_within_same_operator(): void
    {
        // Mismo operator, misma plate → no se carga el mismo vehículo dos
        // veces. uuids distintos para que la violación sea del compuesto
        // y no del unique de uuid.
        $opId = $this->makeOperator();

        DB::table(self::TABLE)->insert($this->validVehicleRow($opId, null, 'AB123CD'));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($this->validVehicleRow($opId, null, 'AB123CD'));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            '(operator_id, plate) debe ser unique — misma patente no se carga dos veces en el mismo operador'
        );
    }

    #[Test]
    public function test_plate_allowed_across_different_operators(): void
    {
        // Operators distintos, misma plate → AMBOS inserts deben pasar.
        // Documenta que el unique NO es global (a diferencia de cuit en
        // generators/operators) y caza regresión a unique global sobre plate.
        $opA = $this->makeOperator('30-11111111-1');
        $opB = $this->makeOperator('30-22222222-2');

        DB::table(self::TABLE)->insert($this->validVehicleRow($opA, null, 'AB999ZZ'));
        DB::table(self::TABLE)->insert($this->validVehicleRow($opB, null, 'AB999ZZ'));

        $count = DB::table(self::TABLE)->where('plate', 'AB999ZZ')->count();
        $this->assertSame(
            2,
            $count,
            'misma plate debe poder cargarse en operadores distintos (no es unique global)'
        );
    }

    // ========================================================================
    // CAPA 5 — Nullable json + cascade FK
    // ========================================================================

    #[Test]
    public function test_allowed_states_is_nullable(): void
    {
        $opId = $this->makeOperator();

        $row = $this->validVehicleRow($opId, null, 'AB100AA');
        $row['allowed_states'] = null;  // explícito

        DB::table(self::TABLE)->insert($row);

        $this->assertDatabaseHas(self::TABLE, ['uuid' => $row['uuid']]);
        $value = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('allowed_states');
        $this->assertNull($value, 'allowed_states debe aceptar null (tasks.md L209)');
    }

    #[Test]
    public function test_force_delete_operator_cascades_vehicles(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // Gate 1 simple: vehicle cuelga directo del operator. cascadeOnDelete
        // dispara en hard delete del operator (escenario extraordinario
        // GDPR/cleanup). Soft delete propio del vehicle es independiente.
        $opId = $this->makeOperator();
        $row = $this->validVehicleRow($opId, null, 'AB100AA');
        DB::table(self::TABLE)->insert($row);
        $vId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        $this->assertDatabaseHas(self::TABLE, ['id' => $vId]);

        DB::table('operators')->where('id', $opId)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['id' => $vId]);
    }
}
