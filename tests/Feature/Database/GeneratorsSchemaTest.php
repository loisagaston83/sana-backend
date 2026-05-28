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
 * Schema test de `generators` (T01-H, tabla #7 del orden FK).
 *
 * Primera tabla de dominio puro post-Spatie. Trae 4 novedades técnicas
 * respecto a T01-A..G:
 *  1. Primer SoftDeletes en tabla raíz de dominio (REGLA-031/032).
 *  2. CUIT unique a nivel sistema (no por operator_id) — H-ADMIN-05.
 *  3. Status enum con 4 valores: prospect, active, suspended, inactive.
 *  4. Primer operator_id FK + index en tabla raíz de dominio.
 *
 * Decisiones aprobadas en gate humano (T01-H PASO 6):
 *  - Cascade FK operator_id → operators: cascadeOnDelete (consistente con
 *    operator_user.php y user_activation_tokens.php). El soft delete de
 *    generator NO propaga; el hard delete de operator SÍ cascadea (escenario
 *    extraordinario tipo GDPR/cleanup).
 *  - Default status: 'prospect' (alta inicial; transición a active vía
 *    GeneratorService según REGLA-035).
 *
 * Driver de tests = SQLite :memory: (phpunit.xml). Las assertions de set de
 * enum son MySQL-only (SQLite no enforza enum por type affinity) y se
 * skippean. NOT NULL, UNIQUE y FK sí se enforzan en SQLite con foreign_keys=ON.
 *
 * El patrón "baseline válido fuera del try/catch" (V13 §5.2) está aplicado en
 * los tests que esperan QueryException por una causa específica: si no hubiera
 * baseline, un RED por "no such table" pasaría engañoso con $threw=true.
 */
class GeneratorsSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'generators';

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

    private function validGeneratorRow(int $operatorId, string $cuit = '30-12345678-9'): array
    {
        return [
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
        ];
    }

    // ========================================================================
    // CAPA 1 — Tabla y columnas
    // ========================================================================

    #[Test]
    public function generators_table_exists(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE), 'la tabla generators debe existir');
    }

    #[Test]
    public function generators_has_all_required_columns(): void
    {
        $this->assertTrue(
            Schema::hasColumns(self::TABLE, [
                'id', 'uuid', 'operator_id', 'business_name', 'cuit',
                'category', 'size', 'sector', 'opds_registration',
                'municipal_license', 'sisa_code', 'caa_number',
                'caa_issued_at', 'caa_expires_at', 'status',
                'status_changed_at', 'status_reason', 'notes',
                'created_at', 'updated_at', 'deleted_at',
            ]),
            'faltan columnas esperadas en generators'
        );
    }

    #[Test]
    public function generators_uuid_is_unique(): void
    {
        $opId = $this->makeOperator();
        $uuid = (string) Str::uuid();

        // Baseline: en RED truena por "no such table" y el test falla acá.
        DB::table(self::TABLE)->insert(array_merge(
            $this->validGeneratorRow($opId, '30-11111111-1'),
            ['uuid' => $uuid]
        ));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert(array_merge(
                $this->validGeneratorRow($opId, '30-22222222-2'),
                ['uuid' => $uuid]
            ));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'uuid debe ser unique');
    }

    #[Test]
    public function generators_has_softDeletes(): void
    {
        // Redundante con generators_has_all_required_columns pero documenta
        // intención: primer SoftDeletes en tabla raíz de dominio (REGLA-031/032).
        $this->assertTrue(
            Schema::hasColumn(self::TABLE, 'deleted_at'),
            'generators debe tener deleted_at: primer SoftDeletes en tabla raíz de dominio (REGLA-031/032)'
        );
    }

    // ========================================================================
    // CAPA 2 — Enums (status, category, size, sector)
    // ========================================================================

    // --- status ---

    #[Test]
    public function status_column_exists(): void
    {
        $this->assertTrue(Schema::hasColumn(self::TABLE, 'status'), 'status debe existir');
    }

    #[Test]
    public function status_defaults_to_prospect_on_insert(): void
    {
        $opId = $this->makeOperator();

        $row = $this->validGeneratorRow($opId);
        $uuid = $row['uuid'];
        unset($row['status']);  // omitir status para verificar default DB

        // En RED truena por "no such table" y el test falla acá.
        DB::table(self::TABLE)->insert($row);

        $inserted = DB::table(self::TABLE)->where('uuid', $uuid)->first();
        $this->assertNotNull($inserted);
        $this->assertSame('prospect', $inserted->status, 'status debe defaultear a prospect (gate humano T01-H)');
    }

    #[Test]
    public function status_rejects_invalid_value_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('La restricción del set de enum solo la aplica MySQL.');
        }

        // Baseline: en RED truena por "no such table" — el test falla acá.
        $opId = $this->makeOperator();
        DB::table(self::TABLE)->insert($this->validGeneratorRow($opId, '30-33333333-3'));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert(array_merge(
                $this->validGeneratorRow($opId, '30-44444444-4'),
                ['status' => 'invalid_status']
            ));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'status debe rechazar valores fuera del set (prospect, active, suspended, inactive)'
        );
    }

    // --- category ---

    #[Test]
    public function category_column_exists(): void
    {
        $this->assertTrue(Schema::hasColumn(self::TABLE, 'category'), 'category debe existir');
    }

    #[Test]
    public function category_is_not_null_without_default(): void
    {
        $opId = $this->makeOperator();

        // Baseline: en RED truena por "no such table" — el test falla acá (correcto).
        DB::table(self::TABLE)->insert($this->validGeneratorRow($opId, '30-aaaaaaaa-1'));

        $row = $this->validGeneratorRow($opId, '30-bbbbbbbb-2');
        unset($row['category']);  // omitir category — debe fallar NOT NULL

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'category debe ser NOT NULL sin default — insert sin valor debe fallar');
    }

    #[Test]
    public function category_rejects_invalid_value_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('La restricción del set de enum solo la aplica MySQL.');
        }

        $opId = $this->makeOperator();
        DB::table(self::TABLE)->insert($this->validGeneratorRow($opId, '30-55555555-5'));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert(array_merge(
                $this->validGeneratorRow($opId, '30-66666666-6'),
                ['category' => 'invalid_category']
            ));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'category debe rechazar valores fuera del set (hospital, clinic, lab, office, pharmacy, vet, other)'
        );
    }

    // --- size ---

    #[Test]
    public function size_column_exists(): void
    {
        $this->assertTrue(Schema::hasColumn(self::TABLE, 'size'), 'size debe existir');
    }

    #[Test]
    public function size_is_not_null_without_default(): void
    {
        $opId = $this->makeOperator();

        // Baseline: en RED truena por "no such table" — el test falla acá.
        DB::table(self::TABLE)->insert($this->validGeneratorRow($opId, '30-cccccccc-3'));

        $row = $this->validGeneratorRow($opId, '30-dddddddd-4');
        unset($row['size']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'size debe ser NOT NULL sin default — insert sin valor debe fallar');
    }

    #[Test]
    public function size_rejects_invalid_value_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('La restricción del set de enum solo la aplica MySQL.');
        }

        $opId = $this->makeOperator();
        DB::table(self::TABLE)->insert($this->validGeneratorRow($opId, '30-77777777-7'));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert(array_merge(
                $this->validGeneratorRow($opId, '30-88888888-8'),
                ['size' => 'invalid_size']
            ));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'size debe rechazar valores fuera del set (large, medium, small)');
    }

    // --- sector ---

    #[Test]
    public function sector_column_exists(): void
    {
        $this->assertTrue(Schema::hasColumn(self::TABLE, 'sector'), 'sector debe existir');
    }

    #[Test]
    public function sector_is_not_null_without_default(): void
    {
        $opId = $this->makeOperator();

        // Baseline: en RED truena por "no such table" — el test falla acá.
        DB::table(self::TABLE)->insert($this->validGeneratorRow($opId, '30-eeeeeeee-5'));

        $row = $this->validGeneratorRow($opId, '30-ffffffff-6');
        unset($row['sector']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'sector debe ser NOT NULL sin default — insert sin valor debe fallar');
    }

    #[Test]
    public function sector_rejects_invalid_value_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('La restricción del set de enum solo la aplica MySQL.');
        }

        $opId = $this->makeOperator();
        DB::table(self::TABLE)->insert($this->validGeneratorRow($opId, '30-99999998-2'));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert(array_merge(
                $this->validGeneratorRow($opId, '30-99999997-3'),
                ['sector' => 'invalid_sector']
            ));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'sector debe rechazar valores fuera del set (public, private)');
    }

    // ========================================================================
    // CAPA 3 — CUIT unique global (no scoped por operator_id)
    // ========================================================================

    #[Test]
    public function cuit_is_unique_globally_across_operators(): void
    {
        $opA = $this->makeOperator('30-11111111-1');
        $opB = $this->makeOperator('30-22222222-2');

        // Generator con operator A, cuit X — en RED truena acá por "no such table".
        DB::table(self::TABLE)->insert($this->validGeneratorRow($opA, '30-99887766-1'));

        // Generator con operator B, MISMO cuit X — debe fallar por unique global.
        $threw = false;
        try {
            DB::table(self::TABLE)->insert($this->validGeneratorRow($opB, '30-99887766-1'));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'cuit es unique a nivel sistema (H-ADMIN-05), no scopeado por operator_id'
        );
    }

    // ========================================================================
    // CAPA 4 — FK cascade + SoftDeletes asimetría
    // ========================================================================

    #[Test]
    public function generator_cascades_on_operator_hard_delete(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        $opId = $this->makeOperator();
        $row = $this->validGeneratorRow($opId);
        DB::table(self::TABLE)->insert($row);
        $gId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        $this->assertDatabaseHas(self::TABLE, ['id' => $gId]);

        // Hard delete físico del operator — dispara cascade ignorando el
        // SoftDeletes del generator. Escenario extraordinario (GDPR/cleanup),
        // no operativo: en flujo normal nunca se borra un operator físicamente.
        DB::table('operators')->where('id', $opId)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['id' => $gId]);
    }

    #[Test]
    public function generator_soft_delete_does_not_affect_operator(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        $opId = $this->makeOperator();
        $row = $this->validGeneratorRow($opId);
        DB::table(self::TABLE)->insert($row);
        $gId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        // Simular soft delete (DB::table no aplica trait Eloquent — seteo manual).
        // El SoftDeletes de generator no propaga hacia operator: flujo operativo normal.
        DB::table(self::TABLE)->where('id', $gId)->update(['deleted_at' => now()]);

        $this->assertDatabaseHas('operators', ['id' => $opId]);

        $stillThereWithDeletedAt = DB::table(self::TABLE)
            ->where('id', $gId)
            ->whereNotNull('deleted_at')
            ->exists();
        $this->assertTrue(
            $stillThereWithDeletedAt,
            'el generator debe persistir con deleted_at marcado tras un soft delete'
        );
    }
}
