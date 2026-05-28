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
 * Schema test de la tabla `residue_types` (T01-A, tabla #1 del orden FK).
 *
 * Catálogo global compartido entre operadores: sin `operator_id`, sin soft delete.
 * Driver de tests = SQLite :memory: (phpunit.xml). Las assertions de tipo fuerte
 * (char(36), InnoDB, utf8mb4) son solo-MySQL y se skippean en SQLite por type affinity.
 */
class ResidueTypesSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'residue_types';

    /**
     * Fila válida mínima para los tests de comportamiento.
     * `description` y `hazard_class` se omiten a propósito (nullable);
     * `active` se omite para validar el default.
     */
    private function insertValid(array $overrides = []): void
    {
        DB::table(self::TABLE)->insert(array_merge([
            'uuid' => (string) Str::uuid(),
            'code' => 'Y'.uniqid(),
            'name' => 'Residuo de prueba',
            'color_code' => '#FF0000',
        ], $overrides));
    }

    #[Test]
    public function table_exists_with_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE), 'la tabla residue_types debe existir');

        $this->assertTrue(Schema::hasColumns(self::TABLE, [
            'id',
            'uuid',
            'code',
            'name',
            'description',
            'color_code',
            'hazard_class',
            'active',
            'created_at',
            'updated_at',
        ]), 'faltan columnas esperadas en residue_types');
    }

    #[Test]
    public function does_not_have_soft_delete_nor_operator_id(): void
    {
        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'deleted_at'),
            'residue_types NO debe tener deleted_at (catálogo sin soft delete)'
        );

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'operator_id'),
            'residue_types NO debe tener operator_id (catálogo global compartido)'
        );
    }

    #[Test]
    public function code_is_unique(): void
    {
        // En RED (tabla inexistente) este insert lanza QueryException "no such table"
        // y el test falla acá mismo, que es lo deseado. El try/catch de abajo solo
        // captura la violación de unicidad del duplicado, no este insert base.
        $this->insertValid(['code' => 'Y99', 'uuid' => 'a1111111-0000-0000-0000-000000000001']);

        $threw = false;
        try {
            $this->insertValid(['code' => 'Y99', 'uuid' => 'a1111111-0000-0000-0000-000000000002']);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'code debe ser unique a nivel sistema');
    }

    #[Test]
    public function uuid_is_unique(): void
    {
        $this->insertValid(['code' => 'Y-A', 'uuid' => 'b2222222-0000-0000-0000-000000000001']);

        $threw = false;
        try {
            $this->insertValid(['code' => 'Y-B', 'uuid' => 'b2222222-0000-0000-0000-000000000001']);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'uuid debe ser unique');
    }

    #[Test]
    public function active_defaults_to_true(): void
    {
        $this->insertValid(['code' => 'Y-DEF', 'uuid' => 'c3333333-0000-0000-0000-000000000001']);

        $row = DB::table(self::TABLE)->where('code', 'Y-DEF')->first();

        $this->assertNotNull($row);
        $this->assertEquals(1, (int) $row->active, 'active debe defaultear a true');
    }

    #[Test]
    public function nullable_columns_accept_null(): void
    {
        // insertValid omite description y hazard_class → deben aceptar null sin error.
        $this->insertValid(['code' => 'Y-NULL', 'uuid' => 'd4444444-0000-0000-0000-000000000001']);

        $row = DB::table(self::TABLE)->where('code', 'Y-NULL')->first();

        $this->assertNotNull($row);
        $this->assertNull($row->description, 'description debe ser nullable');
        $this->assertNull($row->hazard_class, 'hazard_class debe ser nullable');
    }

    #[Test]
    public function uses_innodb_and_utf8mb4_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('Assertions de motor/charset solo aplican a MySQL.');
        }

        $database = DB::connection()->getDatabaseName();

        $table = DB::selectOne(
            'SELECT ENGINE, TABLE_COLLATION FROM information_schema.TABLES
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ?',
            [$database, self::TABLE]
        );

        $this->assertNotNull($table, 'residue_types no encontrada en information_schema');
        $this->assertSame('InnoDB', $table->ENGINE, 'el motor debe ser InnoDB');
        $this->assertStringStartsWith('utf8mb4', $table->TABLE_COLLATION, 'el charset debe ser utf8mb4');

        // uuid debe ser char(36) exacto (no varchar).
        $uuidColumn = DB::selectOne(
            'SELECT COLUMN_TYPE FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = ? AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$database, self::TABLE, 'uuid']
        );

        $this->assertSame('char(36)', strtolower($uuidColumn->COLUMN_TYPE), 'uuid debe ser char(36)');
    }
}
