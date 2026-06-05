<?php

namespace Tests\Feature\Database;

use App\Models\GeneratorSucursal;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Schema test de `sucursal_residue_type` (SANA-4 / P60) — pivote puro M:N entre
 * generator_sucursales y residue_types. Mismo patrón que vehicle_residue_type /
 * plant_residue_type (patrones 14 + 15): PK compuesta, sin id/operator_id/
 * timestamps; pata dominio (sucursal_id) cascadeOnDelete, pata catálogo
 * (residue_type_id) restrictOnDelete.
 *
 * Driver de tests = SQLite :memory: con foreign_keys=ON.
 */
class SucursalResidueTypeSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'sucursal_residue_type';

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

    private function makeGenerator(int $operatorId, string $cuit = '30-50000000-7'): int
    {
        return DB::table('generators')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'operator_id' => $operatorId,
            'business_name' => 'Generador Test',
            'cuit' => $cuit,
            'category' => 'hospital',
            'size' => 'medium',
            'sector' => 'private',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeSucursal(int $operatorId, int $generatorId, string $alias = 'Sede Central'): int
    {
        return DB::table('generator_sucursales')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'generator_id' => $generatorId,
            'operator_id' => $operatorId,
            'alias' => $alias,
            'address_street' => 'Av. Siempreviva',
            'address_number' => '742',
            'address_apartment' => null,
            'address_city' => 'CABA',
            'address_province' => 'CABA',
            'address_postal_code' => 'C1000',
            'latitude' => -34.6037000,
            'longitude' => -58.3816000,
            'phone' => null,
            'contact_email' => null,
            'business_hours' => null,
            'pickup_window' => '8-12',
            'special_instructions' => null,
            'jurisdiction' => 'caba',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeResidueType(string $code = 'A'): int
    {
        return DB::table('residue_types')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'code' => $code,
            'name' => "Residuo Tipo $code",
            'color_code' => 'red',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ========================================================================
    // CAPA 1 — Estructura: columnas presentes y ausencias firmadas
    // ========================================================================

    #[Test]
    public function test_table_has_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE), 'sucursal_residue_type debe existir como tabla');

        $this->assertTrue(
            Schema::hasColumns(self::TABLE, ['sucursal_id', 'residue_type_id']),
            'faltan columnas esperadas en sucursal_residue_type'
        );
    }

    #[Test]
    public function test_table_has_no_surrogate_id(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE), 'sucursal_residue_type debe existir como tabla');

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'id'),
            'sucursal_residue_type NO debe tener id surrogate — PK compuesta (patrón 14)'
        );
    }

    #[Test]
    public function test_table_has_no_operator_id(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE), 'sucursal_residue_type debe existir como tabla');

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'operator_id'),
            'sucursal_residue_type NO debe tener operator_id — scope vía sucursal_id transitivamente'
        );
    }

    #[Test]
    public function test_table_has_no_timestamps(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE), 'sucursal_residue_type debe existir como tabla');

        $this->assertFalse(Schema::hasColumn(self::TABLE, 'created_at'), 'sucursal_residue_type NO debe tener created_at');
        $this->assertFalse(Schema::hasColumn(self::TABLE, 'updated_at'), 'sucursal_residue_type NO debe tener updated_at');
    }

    // ========================================================================
    // CAPA 2 — PK compuesta (patrón 14)
    // ========================================================================

    #[Test]
    public function test_duplicate_pair_violates_pk(): void
    {
        $opId = $this->makeOperator();
        $genId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($opId, $genId);
        $rtId = $this->makeResidueType('A');

        DB::table(self::TABLE)->insert(['sucursal_id' => $sId, 'residue_type_id' => $rtId]);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert(['sucursal_id' => $sId, 'residue_type_id' => $rtId]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'PK compuesta (sucursal_id, residue_type_id) debe bloquear duplicados');
    }

    #[Test]
    public function test_same_sucursal_different_residue_type_allowed(): void
    {
        $opId = $this->makeOperator();
        $genId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($opId, $genId);
        $rtA = $this->makeResidueType('A');
        $rtB = $this->makeResidueType('B');

        DB::table(self::TABLE)->insert(['sucursal_id' => $sId, 'residue_type_id' => $rtA]);
        DB::table(self::TABLE)->insert(['sucursal_id' => $sId, 'residue_type_id' => $rtB]);

        $count = DB::table(self::TABLE)->where('sucursal_id', $sId)->count();
        $this->assertSame(2, $count, 'una sucursal debe poder esperar N tipos de residuo');
    }

    #[Test]
    public function test_same_residue_type_different_sucursal_allowed(): void
    {
        $opId = $this->makeOperator();
        $genId = $this->makeGenerator($opId);
        $s1 = $this->makeSucursal($opId, $genId, 'Sede A');
        $s2 = $this->makeSucursal($opId, $genId, 'Sede B');
        $rtId = $this->makeResidueType('A');

        DB::table(self::TABLE)->insert(['sucursal_id' => $s1, 'residue_type_id' => $rtId]);
        DB::table(self::TABLE)->insert(['sucursal_id' => $s2, 'residue_type_id' => $rtId]);

        $count = DB::table(self::TABLE)->where('residue_type_id', $rtId)->count();
        $this->assertSame(2, $count, 'un residue_type debe poder estar en N sucursales');
    }

    // ========================================================================
    // CAPA 3 — Cascade pata dominio (sucursal_id)
    // ========================================================================

    #[Test]
    public function test_force_delete_sucursal_cascades_pivot(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        $opId = $this->makeOperator();
        $genId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($opId, $genId);
        $rtId = $this->makeResidueType('A');
        DB::table(self::TABLE)->insert(['sucursal_id' => $sId, 'residue_type_id' => $rtId]);

        $this->assertDatabaseHas(self::TABLE, ['sucursal_id' => $sId, 'residue_type_id' => $rtId]);

        DB::table('generator_sucursales')->where('id', $sId)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['sucursal_id' => $sId]);
    }

    #[Test]
    public function test_soft_delete_sucursal_does_not_remove_pivot(): void
    {
        $opId = $this->makeOperator();
        $genId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($opId, $genId);
        $rtId = $this->makeResidueType('A');
        DB::table(self::TABLE)->insert(['sucursal_id' => $sId, 'residue_type_id' => $rtId]);

        DB::table('generator_sucursales')->where('id', $sId)->update(['deleted_at' => now()]);

        $this->assertDatabaseHas(self::TABLE, ['sucursal_id' => $sId, 'residue_type_id' => $rtId]);
    }

    // ========================================================================
    // CAPA 4 — Restrict pata catálogo (patrón 15)
    // ========================================================================

    #[Test]
    public function test_delete_residue_type_in_use_is_restricted(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        $opId = $this->makeOperator();
        $genId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($opId, $genId);
        $rtId = $this->makeResidueType('A');
        DB::table(self::TABLE)->insert(['sucursal_id' => $sId, 'residue_type_id' => $rtId]);

        $threw = false;
        try {
            DB::table('residue_types')->where('id', $rtId)->delete();
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'residue_type EN USO debe estar protegido por restrictOnDelete (patrón 15)');
        $this->assertDatabaseHas('residue_types', ['id' => $rtId]);
        $this->assertDatabaseHas(self::TABLE, ['sucursal_id' => $sId, 'residue_type_id' => $rtId]);
    }

    #[Test]
    public function test_relation_returns_expected_residue_types(): void
    {
        // Relación Eloquent GeneratorSucursal::residueTypes() — fuente de
        // expected_residue_types en F1. Verifica el wiring del belongsToMany.
        $opId = $this->makeOperator();
        $genId = $this->makeGenerator($opId);
        $sId = $this->makeSucursal($opId, $genId);
        $rtA = $this->makeResidueType('A');
        $rtB = $this->makeResidueType('B');
        DB::table(self::TABLE)->insert(['sucursal_id' => $sId, 'residue_type_id' => $rtA]);
        DB::table(self::TABLE)->insert(['sucursal_id' => $sId, 'residue_type_id' => $rtB]);

        $sucursal = GeneratorSucursal::withoutGlobalScopes()->find($sId);

        $this->assertCount(2, $sucursal->residueTypes, 'residueTypes() debe devolver los tipos esperados de la sucursal');
    }
}
