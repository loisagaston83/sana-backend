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
 * Schema test de `generator_responsibles` (T01-J, tabla #9 del orden FK).
 *
 * Primer modelo de SANA-1 SIN SoftDeletes propio. La baja lógica vive
 * en la columna `active`. Fuentes materiales de la decisión (NO se cita
 * el label informal "GAP-2", que no tiene fuente canónica trazable en
 * research.md / plan.md / spec.md — deuda documental conocida):
 *  - data-model.md §4 L337: "active boolean default true | desactivar
 *    ≠ borrar (no invalida troqueles firmados)".
 *  - contracts/generators.md L570-572: "Soft delete no aplicado en
 *    generator_responsibles ... La baja lógica es vía active = false.
 *    DELETE físico permitido solo si no tiene troqueles firmados
 *    (validación completa en SANA-4)".
 *
 * Patrón 10 sabor 3: padre (generator_sucursales) con SoftDeletes /
 * hijo (generator_responsibles) sin SoftDeletes. El cascade del padre
 * solo dispara en forceDelete; soft delete del padre es UPDATE de
 * deleted_at y no toca esta tabla.
 *
 * Patrón 13 (nuevo en T01-J): unique compuesto scopeado por padre —
 * (sucursal_id, dni). NO es unique global (una persona puede ser
 * responsible en sucursales de operadores distintos, o en sucursales
 * distintas del mismo operador) ni unique por operator_id; el scope
 * correcto es la sucursal. Aprobado en gate humano T01-J (Q1 del
 * inventario read-only).
 *
 * Decisiones aprobadas en gate humano (T01-J PASO 6):
 *  - FK sucursal_id: cascadeOnDelete. Escenario real esperado = soft
 *    delete del padre (UPDATE), que NO dispara cascade; el cascade
 *    físico es extraordinario (GDPR/cleanup). La protección de "no
 *    invalidar troqueles firmados" NO vive en este FK sino en el
 *    futuro pickups.responsible_id (SANA-4), que deberá ser
 *    restrict/nullOnDelete.
 *  - FK operator_id (denormalizado): cascadeOnDelete — patrón 11,
 *    defensa en profundidad, paridad con T01-I.
 *  - dni unique scopeado por sucursal_id (patrón 13).
 *  - Solo idx_responsibles_sucursal_dni (compuesto, UNIQUE) e
 *    idx_responsibles_operator. El idx_responsibles_sucursal simple
 *    queda cubierto por leftmost-prefix del compuesto (patrón 12 —
 *    divergencia deliberada vs tasks.md L203).
 *
 * Driver de tests = SQLite :memory:. NOT NULL, UNIQUE compuesto y FK
 * se enforzan con foreign_keys=ON. No hay enums ni columnas json
 * (la entidad más simple de Gate 1).
 */
class GeneratorResponsiblesSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'generator_responsibles';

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

    private function makeGenerator(int $operatorId, string $cuit = '30-12345678-9'): int
    {
        return DB::table('generators')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'operator_id' => $operatorId,
            'business_name' => 'Test Generator',
            'cuit' => $cuit,
            'category' => 'hospital',
            'size' => 'medium',
            'sector' => 'private',
            'status' => 'prospect',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeSucursal(int $generatorId, int $operatorId, string $alias = 'Sede Central'): int
    {
        return DB::table('generator_sucursales')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'generator_id' => $generatorId,
            'operator_id' => $operatorId,
            'alias' => $alias,
            'address_street' => 'Av. Test',
            'address_number' => '1234',
            'address_city' => 'CABA',
            'address_province' => 'CABA',
            'address_postal_code' => '1000',
            'latitude' => -34.6037000,
            'longitude' => -58.3815900,
            'jurisdiction' => 'caba',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function validResponsibleRow(int $sucursalId, int $operatorId, ?string $uuid = null, ?string $dni = null): array
    {
        return [
            'uuid' => $uuid ?? (string) Str::uuid(),
            'sucursal_id' => $sucursalId,
            'operator_id' => $operatorId,
            'name' => 'María García',
            'dni' => $dni ?? '28456789',
            'role' => 'Jefa de Residuos',
            'phone' => '+54 11 5555-1234',
            'email' => 'maria@test.local',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    // ========================================================================
    // CAPA 1 — Estructura: columnas presentes y ausentes
    // ========================================================================

    #[Test]
    public function test_table_has_expected_columns(): void
    {
        // 12 columnas físicas del schema objetivo. Nota: el prompt del
        // gate cuenta "11 columnas (incluido created_at/updated_at)" — el
        // conteo nominal es 10 + timestamps = 12 físicas (created_at y
        // updated_at son dos columnas separadas).
        // Precondición de tabla para que el RED sea claro:
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'generator_responsibles debe existir como tabla'
        );

        $this->assertTrue(
            Schema::hasColumns(self::TABLE, [
                'id', 'uuid', 'sucursal_id', 'operator_id',
                'name', 'dni', 'role', 'phone', 'email', 'active',
                'created_at', 'updated_at',
            ]),
            'faltan columnas esperadas en generator_responsibles'
        );
    }

    #[Test]
    public function test_table_does_not_have_deleted_at(): void
    {
        // Test contractual de AUSENCIA. Primera tabla SANA-1 sin
        // SoftDeletes: baja lógica vive en `active`. Si alguien suma
        // deleted_at por error, este test caza la regresión.
        // Fuentes materiales: data-model.md §4 L337,
        // contracts/generators.md L570-572.
        // Precondición de tabla: en RED falla acá por tabla inexistente
        // (si solo dejáramos el assertFalse, hasColumn devuelve false
        // sobre tabla inexistente y el test pasaría falsamente).
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'generator_responsibles debe existir como tabla'
        );

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'deleted_at'),
            'generator_responsibles NO debe tener deleted_at — baja lógica es active=false'
        );
    }

    #[Test]
    public function test_table_does_not_have_generator_id(): void
    {
        // Test contractual de AUSENCIA. La relación con generator es
        // transitiva vía sucursal — agregar generator_id sería
        // denormalización extra no justificada por el spec
        // (data-model.md §4 L324-338, tasks.md L197).
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'generator_responsibles debe existir como tabla'
        );

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'generator_id'),
            'generator_responsibles NO debe tener generator_id — relación transitiva vía sucursal_id'
        );
    }

    #[Test]
    public function test_uuid_is_unique(): void
    {
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($gId, $opId);
        $uuid = (string) Str::uuid();

        // Baseline fuera del try: en RED falla acá por tabla inexistente.
        DB::table(self::TABLE)->insert($this->validResponsibleRow($sId, $opId, $uuid, '28456789'));

        $threw = false;
        try {
            // Mismo uuid, distinto dni — la única violación posible es uuid.
            DB::table(self::TABLE)->insert($this->validResponsibleRow($sId, $opId, $uuid, '30111222'));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'uuid debe ser unique');
    }

    // ========================================================================
    // CAPA 2 — NOT NULL cross-driver (patrón 8: SQLite y MySQL aplican)
    // ========================================================================

    #[Test]
    public function test_name_is_not_nullable(): void
    {
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($gId, $opId);

        // Baseline válida fuera del try.
        DB::table(self::TABLE)->insert($this->validResponsibleRow($sId, $opId));

        $row = $this->validResponsibleRow($sId, $opId);
        unset($row['name']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'name es NOT NULL — insert sin name debe fallar');
    }

    #[Test]
    public function test_dni_is_not_nullable(): void
    {
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($gId, $opId);

        DB::table(self::TABLE)->insert($this->validResponsibleRow($sId, $opId));

        $row = $this->validResponsibleRow($sId, $opId);
        unset($row['dni']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'dni es NOT NULL — insert sin dni debe fallar');
    }

    // ========================================================================
    // CAPA 3 — Default cross-driver
    // ========================================================================

    #[Test]
    public function test_active_defaults_to_true(): void
    {
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($gId, $opId);

        $row = $this->validResponsibleRow($sId, $opId);
        $uuid = $row['uuid'];
        unset($row['active']);  // omitir active para verificar default DB

        DB::table(self::TABLE)->insert($row);

        $value = DB::table(self::TABLE)->where('uuid', $uuid)->value('active');
        $this->assertTrue(
            (bool) $value,
            'active debe defaultear a true (cross-driver: SQLite/MySQL devuelven 1)'
        );
    }

    // ========================================================================
    // CAPA 4 — Patrón 13: unique compuesto (sucursal_id, dni)
    // ========================================================================

    #[Test]
    public function test_dni_unique_within_same_sucursal(): void
    {
        // Misma sucursal, mismo DNI → no se carga la misma persona dos
        // veces en la misma sucursal. Scope deliberado (no global, no
        // por operator_id) — aprobado en gate humano T01-J Q1.
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($gId, $opId);

        DB::table(self::TABLE)->insert($this->validResponsibleRow($sId, $opId, null, '28456789'));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($this->validResponsibleRow($sId, $opId, null, '28456789'));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            '(sucursal_id, dni) debe ser unique — misma persona no se carga dos veces en la misma sucursal'
        );
    }

    #[Test]
    public function test_dni_allowed_across_different_sucursales(): void
    {
        // Distinta sucursal, mismo DNI → AMBOS inserts deben pasar sin
        // lanzar. Documenta que el unique NO es global y caza regresión
        // a un eventual unique global sobre dni.
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $sId1 = $this->makeSucursal($gId, $opId, 'Sede Central');
        $sId2 = $this->makeSucursal($gId, $opId, 'Anexo Florida');

        DB::table(self::TABLE)->insert($this->validResponsibleRow($sId1, $opId, null, '28456789'));
        DB::table(self::TABLE)->insert($this->validResponsibleRow($sId2, $opId, null, '28456789'));

        $count = DB::table(self::TABLE)->where('dni', '28456789')->count();
        $this->assertSame(
            2,
            $count,
            'mismo DNI debe poder cargarse en sucursales distintas (no es unique global)'
        );
    }

    // ========================================================================
    // CAPA 5 — Cascade FK (patrón 11 + patrón 10 sabor 3)
    // ========================================================================

    #[Test]
    public function test_force_delete_sucursal_cascades_responsibles(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // Escenario REAL esperado: soft delete del padre (UPDATE
        // deleted_at) — NO dispara cascade. Eso se cubre en
        // test_soft_delete_sucursal_does_not_remove_responsibles.
        // Este test cubre el escenario EXTRAORDINARIO: forceDelete
        // físico del padre (GDPR/cleanup). La protección de "no
        // invalidar troqueles firmados" no vive en este FK sino en el
        // futuro pickups.responsible_id (SANA-4), que deberá ser
        // restrict/nullOnDelete.
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($gId, $opId);
        $row = $this->validResponsibleRow($sId, $opId);
        DB::table(self::TABLE)->insert($row);
        $rId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        $this->assertDatabaseHas(self::TABLE, ['id' => $rId]);

        DB::table('generator_sucursales')->where('id', $sId)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['id' => $rId]);
    }

    #[Test]
    public function test_force_delete_operator_cascades_responsibles(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // Defensa en profundidad (patrón 11). El cascade puede llegar
        // por sucursal_id → sucursal → cascade vía operator_id de
        // sucursal, o por responsibles.operator_id directo. Ambas
        // rutas limpian — este test no aísla cuál se disparó, solo
        // valida idempotencia respecto al orden de evaluación de FKs.
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($gId, $opId);
        $row = $this->validResponsibleRow($sId, $opId);
        DB::table(self::TABLE)->insert($row);
        $rId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        $this->assertDatabaseHas(self::TABLE, ['id' => $rId]);

        DB::table('operators')->where('id', $opId)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['id' => $rId]);
    }

    #[Test]
    public function test_soft_delete_sucursal_does_not_remove_responsibles(): void
    {
        // Patrón 10 sabor 3: padre con SoftDeletes, hijo sin
        // SoftDeletes. Soft delete del padre = UPDATE deleted_at — no
        // DELETE — y el FK cascade no dispara. El responsible queda
        // intacto. No requiere FK guard: es solo un UPDATE, no depende
        // de FK enforcement.
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($gId, $opId);
        $row = $this->validResponsibleRow($sId, $opId);
        DB::table(self::TABLE)->insert($row);
        $rId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        DB::table('generator_sucursales')->where('id', $sId)->update(['deleted_at' => now()]);

        $this->assertDatabaseHas(self::TABLE, ['id' => $rId]);
    }
}
