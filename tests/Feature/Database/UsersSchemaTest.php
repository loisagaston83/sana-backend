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
 * Schema test de la tabla `users` tras el ALTER (T01-C, tabla #3 del orden FK).
 *
 * `users` es un ALTER, no un CREATE: la tabla base la trae el skeleton de Laravel 12.
 * Esta migración suma los campos SANA (status, activated_at, etc.) más `uuid` y
 * `deleted_at` (Decisión 2 del PASO 3).
 *
 * Particularidades:
 *  - users es n:m con operators vía operator_user → NO debe tener `operator_id`.
 *  - Es la PRIMERA tabla del proyecto con soft delete (`deleted_at`).
 *  - Driver de tests = SQLite :memory:; las assertions solo-MySQL skippean.
 */
class UsersSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'users';

    /**
     * Fila válida mínima. Satisface los NOT NULL del skeleton (name, email, password)
     * y los nuevos NOT NULL del ALTER (uuid). `status`, `failed_login_attempts` y los
     * nullable se omiten a propósito para validar defaults / nullability.
     */
    private function insertValid(array $overrides = []): void
    {
        DB::table(self::TABLE)->insert(array_merge([
            'uuid' => (string) Str::uuid(),
            'name' => 'Test User',
            'email' => 'user_'.uniqid('', true).'@example.test',
            'password' => 'hashed_password_placeholder',
        ], $overrides));
    }

    #[Test]
    public function table_exists(): void
    {
        // Sanity check: el skeleton ya provee la tabla, esto pasa siempre.
        // No es un RED real; sirve para detectar si algo accidentalmente la borrase.
        $this->assertTrue(Schema::hasTable(self::TABLE), 'la tabla users debe existir (skeleton)');
    }

    #[Test]
    public function base_columns_preserved(): void
    {
        // Pasa en RED y GREEN: detecta si el ALTER accidentalmente tira columnas base.
        $this->assertTrue(Schema::hasColumns(self::TABLE, [
            'id',
            'name',
            'email',
            'email_verified_at',
            'password',
            'remember_token',
            'created_at',
            'updated_at',
        ]), 'el ALTER no debe tocar las columnas base del skeleton');
    }

    #[Test]
    public function has_new_sana_columns(): void
    {
        // Este es el RED real: las columnas nuevas no existen hasta el ALTER.
        $this->assertTrue(Schema::hasColumns(self::TABLE, [
            'uuid',
            'status',
            'activated_at',
            'last_login_at',
            'failed_login_attempts',
            'locked_until',
            'deleted_at',
        ]), 'faltan columnas SANA en users (T01-C)');
    }

    #[Test]
    public function has_soft_delete_but_no_operator_id(): void
    {
        // assertTrue(deleted_at) falla en RED; assertFalse(operator_id) pasa siempre
        // (users es n:m con operators vía operator_user, no usa BelongsToOperator).
        $this->assertTrue(
            Schema::hasColumn(self::TABLE, 'deleted_at'),
            'users debe tener deleted_at (SoftDeletes, primera tabla del proyecto con SD)'
        );

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'operator_id'),
            'users NO debe tener operator_id (membresía vía operator_user)'
        );
    }

    #[Test]
    public function uuid_is_unique(): void
    {
        // En RED el primer insert falla por "no such column: uuid" → el test falla acá
        // (deseado). El try/catch de abajo captura solo la violación de unicidad.
        $this->insertValid([
            'uuid' => 'a1111111-0000-0000-0000-000000000001',
            'email' => 'u_uniq_1@example.test',
        ]);

        $threw = false;
        try {
            $this->insertValid([
                'uuid' => 'a1111111-0000-0000-0000-000000000001',
                'email' => 'u_uniq_2@example.test',
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'uuid debe ser unique');
    }

    #[Test]
    public function status_defaults_to_pending_activation(): void
    {
        $this->insertValid([
            'uuid' => 'b2222222-0000-0000-0000-000000000001',
            'email' => 'u_status_default@example.test',
        ]);

        $row = DB::table(self::TABLE)->where('email', 'u_status_default@example.test')->first();

        $this->assertNotNull($row);
        $this->assertSame('pending_activation', $row->status, 'status debe defaultear a pending_activation');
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
                'uuid' => 'c3333333-0000-0000-0000-000000000001',
                'email' => 'u_status_invalid@example.test',
                'status' => 'invalid_status',
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'status debe rechazar valores fuera del set (active, suspended, pending_activation)');
    }

    #[Test]
    public function failed_login_attempts_defaults_to_zero(): void
    {
        $this->insertValid([
            'uuid' => 'd4444444-0000-0000-0000-000000000001',
            'email' => 'u_fla_default@example.test',
        ]);

        $row = DB::table(self::TABLE)->where('email', 'u_fla_default@example.test')->first();

        $this->assertNotNull($row);
        $this->assertSame(0, (int) $row->failed_login_attempts, 'failed_login_attempts debe defaultear a 0');
    }

    #[Test]
    public function nullable_new_columns_accept_null(): void
    {
        $this->insertValid([
            'uuid' => 'e5555555-0000-0000-0000-000000000001',
            'email' => 'u_nullable@example.test',
            'activated_at' => null,
            'last_login_at' => null,
            'locked_until' => null,
        ]);

        $row = DB::table(self::TABLE)->where('email', 'u_nullable@example.test')->first();

        $this->assertNotNull($row);
        $this->assertNull($row->activated_at, 'activated_at debe ser nullable');
        $this->assertNull($row->last_login_at, 'last_login_at debe ser nullable');
        $this->assertNull($row->locked_until, 'locked_until debe ser nullable');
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

        $this->assertNotNull($table, 'users no encontrada en information_schema');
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
