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
 * Schema test de `generator_sucursales` (T01-I, tabla #8 del orden FK).
 *
 * Primera tabla hija de generators con operator_id denormalizado [Gate 1].
 * Novedades arquitectónicas respecto a T01-A..H:
 *  1. operator_id denormalizado físicamente (FK a operators) — defensa en
 *     profundidad respecto al cascade vía generator_id → generator.operator_id.
 *     La consistencia operator_id == generator.operator_id se garantiza por
 *     trait BelongsToOperator (T03), NO por schema (data-model §10 L525,
 *     "seteado desde generator en creating").
 *  2. Primer hijo de un padre con SoftDeletes (generators). Patrón 10 V14:
 *     cascadeOnDelete en la FK SOLO se dispara en forceDelete del padre
 *     (hard delete físico); soft delete del padre es UPDATE de deleted_at,
 *     no DELETE, y no propaga.
 *
 * Decisiones aprobadas en gate humano (T01-I PASO 6):
 *  - FK generator_id: cascadeOnDelete (patrón 10 V14 — cascade solo en forceDelete).
 *  - FK operator_id (denormalizado): cascadeOnDelete (defensa en profundidad).
 *  - Consistencia operator_id↔generator.operator_id NO se valida en schema.
 *  - idx_sucursales_generator se agrega explícito (paridad SQLite/MySQL).
 *  - Sin unique compuesto (alias es libre, no hay code interno).
 *
 * Driver de tests = SQLite :memory:. La assertion del set de enum es
 * MySQL-only y se skippea. NOT NULL, UNIQUE y FK sí se enforzan con
 * foreign_keys=ON.
 */
class GeneratorSucursalesSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'generator_sucursales';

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

    private function validSucursalRow(int $generatorId, int $operatorId, ?string $uuid = null): array
    {
        return [
            'uuid' => $uuid ?? (string) Str::uuid(),
            'generator_id' => $generatorId,
            'operator_id' => $operatorId,
            'alias' => 'Sede Central',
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
        ];
    }

    // ========================================================================
    // CAPA 1 — Tabla y columnas
    // ========================================================================

    #[Test]
    public function generator_sucursales_table_exists(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE), 'la tabla generator_sucursales debe existir');
    }

    #[Test]
    public function generator_sucursales_has_all_required_columns(): void
    {
        $this->assertTrue(
            Schema::hasColumns(self::TABLE, [
                'id', 'uuid', 'generator_id', 'operator_id', 'alias',
                'address_street', 'address_number', 'address_apartment',
                'address_city', 'address_province', 'address_postal_code',
                'latitude', 'longitude', 'phone', 'contact_email',
                'business_hours', 'pickup_window', 'special_instructions',
                'jurisdiction', 'active',
                'created_at', 'updated_at', 'deleted_at',
            ]),
            'faltan columnas esperadas en generator_sucursales'
        );
    }

    #[Test]
    public function generator_sucursales_uuid_is_unique(): void
    {
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $uuid = (string) Str::uuid();

        // Baseline: en RED truena por "no such table" — el test falla acá.
        DB::table(self::TABLE)->insert($this->validSucursalRow($gId, $opId, $uuid));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($this->validSucursalRow($gId, $opId, $uuid));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'uuid debe ser unique');
    }

    #[Test]
    public function generator_sucursales_has_softDeletes(): void
    {
        // Primer hijo de generators con SoftDeletes propio. El cascade del padre
        // solo dispara en forceDelete; soft delete del padre no toca esta tabla.
        $this->assertTrue(
            Schema::hasColumn(self::TABLE, 'deleted_at'),
            'generator_sucursales debe tener deleted_at (REGLA-031)'
        );
    }

    // ========================================================================
    // CAPA 2 — Enum jurisdiction + boolean active
    // ========================================================================

    #[Test]
    public function jurisdiction_column_exists(): void
    {
        $this->assertTrue(Schema::hasColumn(self::TABLE, 'jurisdiction'), 'jurisdiction debe existir');
    }

    #[Test]
    public function jurisdiction_is_not_null_without_default(): void
    {
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);

        // Baseline: en RED truena por "no such table" — el test falla acá.
        DB::table(self::TABLE)->insert($this->validSucursalRow($gId, $opId));

        $row = $this->validSucursalRow($gId, $opId);
        unset($row['jurisdiction']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'jurisdiction es NOT NULL sin default — insert sin valor debe fallar');
    }

    #[Test]
    public function jurisdiction_rejects_invalid_value_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('La restricción del set de enum solo la aplica MySQL.');
        }

        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);

        // Baseline válida fuera del try.
        DB::table(self::TABLE)->insert($this->validSucursalRow($gId, $opId));

        $threw = false;
        try {
            DB::table(self::TABLE)->insert(array_merge(
                $this->validSucursalRow($gId, $opId),
                ['jurisdiction' => 'invalido']
            ));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'jurisdiction debe rechazar valores fuera del set (nacional, baires_provincia, caba, larioja, otro)'
        );
    }

    #[Test]
    public function active_column_exists(): void
    {
        $this->assertTrue(Schema::hasColumn(self::TABLE, 'active'), 'active debe existir');
    }

    #[Test]
    public function active_defaults_to_true_on_insert(): void
    {
        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);

        $row = $this->validSucursalRow($gId, $opId);
        $uuid = $row['uuid'];
        unset($row['active']);  // omitir active para verificar default DB

        // En RED truena por "no such table" — el test falla acá.
        DB::table(self::TABLE)->insert($row);

        $value = DB::table(self::TABLE)->where('uuid', $uuid)->value('active');
        $this->assertTrue(
            (bool) $value,
            'active debe defaultear a true (boolean, cross-driver: SQLite/MySQL devuelven 1)'
        );
    }

    // ========================================================================
    // CAPA 3 — FK generator_id (cascade en forceDelete vs sobrevive soft delete)
    // ========================================================================

    #[Test]
    public function sucursales_cascade_on_generator_force_delete(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $row = $this->validSucursalRow($gId, $opId);
        DB::table(self::TABLE)->insert($row);
        $sId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        $this->assertDatabaseHas(self::TABLE, ['id' => $sId]);

        // DB::table()->delete() es DELETE físico (force) — bypassea SoftDeletes
        // de Eloquent. El cascadeOnDelete dispara y limpia la sucursal.
        DB::table('generators')->where('id', $gId)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['id' => $sId]);
    }

    #[Test]
    public function sucursales_survive_generator_soft_delete(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $row = $this->validSucursalRow($gId, $opId);
        DB::table(self::TABLE)->insert($row);
        $sId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        // Soft delete del padre es UPDATE, no DELETE. Cascade no dispara.
        // La sucursal queda intacta — flujo operativo normal.
        DB::table('generators')->where('id', $gId)->update(['deleted_at' => now()]);

        $this->assertDatabaseHas(self::TABLE, [
            'id' => $sId,
            'deleted_at' => null,
        ]);
    }

    // ========================================================================
    // CAPA 4 — FK operator_id denormalizado (defensa en profundidad)
    // ========================================================================

    #[Test]
    public function sucursales_cascade_on_operator_force_delete(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        $opId = $this->makeOperator();
        $gId = $this->makeGenerator($opId);
        $row = $this->validSucursalRow($gId, $opId);
        DB::table(self::TABLE)->insert($row);
        $sId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        $this->assertDatabaseHas(self::TABLE, ['id' => $sId]);

        // Defensa en profundidad: cascade puede llegar vía generators o vía
        // operator_id directo. Cualquier ruta limpia el árbol. Idempotente
        // respecto al orden de evaluación de FKs.
        DB::table('operators')->where('id', $opId)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['id' => $sId]);
    }
}
