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
 * Schema test de la tabla `operators` (T01-B, tabla #2 del orden FK).
 *
 * Tenant raíz: sin `operator_id`, sin soft delete (data-model §1 explícito).
 * Driver de tests = SQLite :memory: (phpunit.xml). Las assertions de tipo fuerte
 * (char(36), InnoDB, utf8mb4) y la restricción del set de enum son solo-MySQL
 * y se skippean en SQLite por type affinity.
 */
class OperatorsSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'operators';

    /**
     * Fila válida mínima. `default_timezone`, `default_currency` y `status`
     * se omiten a propósito para validar sus defaults; los nullable también.
     */
    private function insertValid(array $overrides = []): void
    {
        DB::table(self::TABLE)->insert(array_merge([
            'uuid' => (string) Str::uuid(),
            'business_name' => 'Operador de prueba',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ], $overrides));
    }

    #[Test]
    public function table_exists_with_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE), 'la tabla operators debe existir');

        $this->assertTrue(Schema::hasColumns(self::TABLE, [
            'id',
            'uuid',
            'business_name',
            'cuit',
            'caa_number',
            'caa_expires_at',
            'municipal_license',
            'provincial_license',
            'default_timezone',
            'default_currency',
            'logo_url',
            'status',
            'created_at',
            'updated_at',
        ]), 'faltan columnas esperadas en operators');
    }

    #[Test]
    public function does_not_have_soft_delete_nor_operator_id(): void
    {
        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'deleted_at'),
            'operators NO debe tener deleted_at (sin soft delete, data-model §1)'
        );

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'operator_id'),
            'operators NO debe tener operator_id (es el tenant raíz)'
        );
    }

    #[Test]
    public function cuit_is_unique(): void
    {
        // En RED (tabla inexistente) este insert base lanza QueryException "no such table"
        // y el test falla acá, que es lo deseado. El try/catch de abajo captura solo la
        // violación de unicidad del duplicado.
        $this->insertValid(['cuit' => '30-71234567-4', 'uuid' => 'a1111111-0000-0000-0000-000000000001']);

        $threw = false;
        try {
            $this->insertValid(['cuit' => '30-71234567-4', 'uuid' => 'a1111111-0000-0000-0000-000000000002']);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'cuit debe ser unique a nivel sistema');
    }

    #[Test]
    public function uuid_is_unique(): void
    {
        $this->insertValid(['cuit' => '30-71234560-1', 'uuid' => 'b2222222-0000-0000-0000-000000000001']);

        $threw = false;
        try {
            $this->insertValid(['cuit' => '30-71234561-9', 'uuid' => 'b2222222-0000-0000-0000-000000000001']);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'uuid debe ser unique');
    }

    #[Test]
    public function default_timezone_and_currency(): void
    {
        $this->insertValid(['cuit' => '30-71234562-7', 'uuid' => 'c3333333-0000-0000-0000-000000000001']);

        $row = DB::table(self::TABLE)->where('uuid', 'c3333333-0000-0000-0000-000000000001')->first();

        $this->assertNotNull($row);
        $this->assertSame('America/Argentina/Buenos_Aires', $row->default_timezone, 'default_timezone debe defaultear a America/Argentina/Buenos_Aires');
        $this->assertSame('ARS', $row->default_currency, 'default_currency debe defaultear a ARS');
    }

    #[Test]
    public function status_defaults_to_active(): void
    {
        $this->insertValid(['cuit' => '30-71234563-5', 'uuid' => 'd4444444-0000-0000-0000-000000000001']);

        $row = DB::table(self::TABLE)->where('uuid', 'd4444444-0000-0000-0000-000000000001')->first();

        $this->assertNotNull($row);
        $this->assertSame('active', $row->status, 'status debe defaultear a active');
    }

    #[Test]
    public function status_rejects_invalid_value_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('La restricción del set de enum solo la aplica MySQL.');
        }

        $threw = false;
        try {
            $this->insertValid([
                'cuit' => '30-71234564-3',
                'uuid' => 'e5555555-0000-0000-0000-000000000001',
                'status' => 'invalid_status',
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'status debe rechazar valores fuera del set (active, suspended)');
    }

    #[Test]
    public function nullable_columns_accept_null(): void
    {
        $this->insertValid([
            'cuit' => '30-71234565-1',
            'uuid' => 'f6666666-0000-0000-0000-000000000001',
            'caa_number' => null,
            'caa_expires_at' => null,
            'municipal_license' => null,
            'provincial_license' => null,
            'logo_url' => null,
        ]);

        $row = DB::table(self::TABLE)->where('uuid', 'f6666666-0000-0000-0000-000000000001')->first();

        $this->assertNotNull($row);
        $this->assertNull($row->caa_number, 'caa_number debe ser nullable');
        $this->assertNull($row->caa_expires_at, 'caa_expires_at debe ser nullable');
        $this->assertNull($row->municipal_license, 'municipal_license debe ser nullable');
        $this->assertNull($row->provincial_license, 'provincial_license debe ser nullable');
        $this->assertNull($row->logo_url, 'logo_url debe ser nullable');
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

        $this->assertNotNull($table, 'operators no encontrada en information_schema');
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
