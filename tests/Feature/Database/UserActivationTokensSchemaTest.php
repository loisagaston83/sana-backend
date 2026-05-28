<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Schema test de `user_activation_tokens` (T01-D, tabla #4 del orden FK).
 *
 * Particularidades:
 *  - Primera tabla con FK física (`user_id` → `users.id`).
 *  - Solo `created_at` (sin `updated_at`) — tasks.md T01-D literal.
 *  - No lleva `operator_id` (cuelga de un user global).
 *
 * El test #6 (`foreign_key_enforcement_is_active_on_sqlite`) es un guard
 * meta: si el entorno tuviera FK off, todos los tests futuros de FK
 * pasarían vacuamente. Su pass real confirma que el resto vale.
 */
class UserActivationTokensSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'user_activation_tokens';

    /**
     * Inserta una fila válida. Si no se provee `user_id`, crea un user
     * vía factory para satisfacer la FK.
     */
    private function insertValidToken(array $overrides = []): void
    {
        if (! isset($overrides['user_id'])) {
            $overrides['user_id'] = User::factory()->create()->id;
        }

        DB::table(self::TABLE)->insert(array_merge([
            'token' => 'tok_'.uniqid('', true),
            'expires_at' => now()->addDays(2),
            'created_at' => now(),
        ], $overrides));
    }

    private function foreignKeyEnforcementActive(): bool
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return true; // MySQL siempre enforza FKs.
        }

        return (bool) DB::selectOne('PRAGMA foreign_keys')->foreign_keys;
    }

    #[Test]
    public function table_exists_with_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE), 'la tabla user_activation_tokens debe existir');

        $this->assertTrue(Schema::hasColumns(self::TABLE, [
            'id',
            'user_id',
            'token',
            'expires_at',
            'used_at',
            'created_at',
        ]), 'faltan columnas esperadas en user_activation_tokens');
    }

    #[Test]
    public function does_not_have_updated_at_nor_operator_id(): void
    {
        // En RED pasa vacuamente (limitación inherente de assertions negativas
        // sobre tablas inexistentes). En GREEN sí verifica de verdad.
        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'updated_at'),
            'user_activation_tokens NO debe tener updated_at (tasks.md: solo created_at)'
        );
        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'operator_id'),
            'user_activation_tokens NO debe tener operator_id (cuelga de user global)'
        );
        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'deleted_at'),
            'user_activation_tokens NO debe tener deleted_at (sin soft delete)'
        );
    }

    #[Test]
    public function token_is_unique(): void
    {
        $user = User::factory()->create();

        // En RED el primer insert falla por "no such table" → test falla acá.
        // El try/catch de abajo captura solo la violación de unicidad del duplicado.
        $this->insertValidToken(['user_id' => $user->id, 'token' => 'tok_duplicate']);

        $threw = false;
        try {
            $this->insertValidToken(['user_id' => $user->id, 'token' => 'tok_duplicate']);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'token debe ser unique');
    }

    #[Test]
    public function used_at_accepts_null(): void
    {
        $user = User::factory()->create();

        $this->insertValidToken([
            'user_id' => $user->id,
            'token' => 'tok_nullable_used_at',
            'used_at' => null,
        ]);

        $row = DB::table(self::TABLE)->where('token', 'tok_nullable_used_at')->first();

        $this->assertNotNull($row);
        $this->assertNull($row->used_at, 'used_at debe ser nullable');
    }

    #[Test]
    public function foreign_key_to_users_enforced(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // Baseline: en RED este insert falla por "no such table" y el test
        // se rompe acá (correcto). En GREEN pasa y abre la puerta al try/catch
        // de abajo, que entonces sí valida la FK por la razón correcta.
        $this->insertValidToken(['token' => 'tok_fk_baseline']);

        $threw = false;
        try {
            // user_id inexistente; debe violar la FK.
            $this->insertValidToken([
                'user_id' => 999999,
                'token' => 'tok_orphan',
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'la FK user_id → users debe rechazar user_id inexistentes');
    }

    #[Test]
    public function foreign_key_enforcement_is_active_on_sqlite(): void
    {
        // Test meta: si SQLite corriera con FKs off, todos los tests de FK del
        // proyecto pasarían vacuamente. Este guard falla con mensaje claro si
        // alguien apaga `foreign_key_constraints` en config/database.php.
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->markTestSkipped('Only relevant for SQLite.');
        }

        $enforced = (bool) DB::selectOne('PRAGMA foreign_keys')->foreign_keys;

        $this->assertTrue(
            $enforced,
            'SQLite FK enforcement should be ON for the test suite. '
            .'Check phpunit.xml or config/database.php (sqlite.foreign_key_constraints).'
        );
    }

    #[Test]
    public function created_at_defaults_to_now_on_mysql(): void
    {
        // useCurrent() en MySQL aplica DEFAULT CURRENT_TIMESTAMP de forma confiable.
        // En SQLite la traducción depende de la versión; lo dejamos fuera por seguridad.
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('useCurrent() solo se verifica en MySQL.');
        }

        $user = User::factory()->create();

        DB::table(self::TABLE)->insert([
            'user_id' => $user->id,
            'token' => 'tok_no_created_at',
            'expires_at' => now()->addDays(2),
            // created_at omitido a propósito.
        ]);

        $row = DB::table(self::TABLE)->where('token', 'tok_no_created_at')->first();

        $this->assertNotNull($row);
        $this->assertNotNull($row->created_at, 'created_at debe popularse por DEFAULT CURRENT_TIMESTAMP');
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

        $this->assertNotNull($table, 'user_activation_tokens no encontrada en information_schema');
        $this->assertSame('InnoDB', $table->ENGINE, 'el motor debe ser InnoDB');
        $this->assertStringStartsWith('utf8mb4', $table->TABLE_COLLATION, 'el charset debe ser utf8mb4');
    }
}
