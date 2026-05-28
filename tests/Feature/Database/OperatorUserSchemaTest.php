<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Schema test de `operator_user` (T01-F, tabla #5 del orden FK).
 *
 * Tabla de membresía con metadata propia (joined_at, status, timestamps + id propio),
 * no un pivot simple. Lleva DOS FKs físicas (operator_id, user_id) con cascadeOnDelete
 * y el PRIMER UNIQUE COMPUESTO del proyecto: (operator_id, user_id) como
 * `idx_operator_user`.
 *
 * El test #9 del plan se partió en dos métodos (cascade_on_delete_user_* y
 * cascade_on_delete_operator_*) porque son FKs distintas y separarlas facilita
 * diagnosticar cuál falla.
 */
class OperatorUserSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'operator_user';

    private function foreignKeyEnforcementActive(): bool
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return true;
        }

        return (bool) DB::selectOne('PRAGMA foreign_keys')->foreign_keys;
    }

    /**
     * Crea un operador y un usuario, devuelve [operator_id, user_id].
     * Inserta operator via DB::table porque todavía no hay OperatorFactory (T03).
     */
    private function seedOperatorAndUser(): array
    {
        $operatorId = DB::table('operators')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'business_name' => 'Operador membership test',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $userId = User::factory()->create()->id;

        return [$operatorId, $userId];
    }

    private function insertValidMembership(array $overrides = []): void
    {
        if (! isset($overrides['operator_id']) || ! isset($overrides['user_id'])) {
            [$opId, $userId] = $this->seedOperatorAndUser();
            $overrides += ['operator_id' => $opId, 'user_id' => $userId];
        }

        DB::table(self::TABLE)->insert(array_merge([
            'joined_at' => now(),
            'created_at' => now(),
            'updated_at' => now(),
        ], $overrides));
    }

    #[Test]
    public function table_exists_with_expected_columns(): void
    {
        $this->assertTrue(Schema::hasTable(self::TABLE), 'la tabla operator_user debe existir');

        $this->assertTrue(Schema::hasColumns(self::TABLE, [
            'id',
            'operator_id',
            'user_id',
            'joined_at',
            'status',
            'created_at',
            'updated_at',
        ]), 'faltan columnas esperadas en operator_user');
    }

    #[Test]
    public function does_not_have_deleted_at(): void
    {
        // operator_user no usa soft delete: el estado lo lleva `status` (active|revoked).
        // Pasa vacuamente en RED (limitación inherente de assertions negativas).
        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'deleted_at'),
            'operator_user NO debe tener deleted_at (estado vía status enum)'
        );
    }

    #[Test]
    public function unique_composite_operator_user(): void
    {
        [$operatorId, $userId] = $this->seedOperatorAndUser();

        // Baseline: en RED truena por "no such table" y el test falla acá.
        $this->insertValidMembership(['operator_id' => $operatorId, 'user_id' => $userId]);

        $threw = false;
        try {
            $this->insertValidMembership([
                'operator_id' => $operatorId,
                'user_id' => $userId,
                'joined_at' => now()->addDay(),
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, '(operator_id, user_id) debe ser unique compuesto');
    }

    #[Test]
    public function fk_operator_id_enforced(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // Baseline con FKs válidas — en RED truena por tabla ausente y el test
        // falla acá (correcto). En GREEN abre la puerta al try/catch.
        $this->insertValidMembership();

        $userId = User::factory()->create()->id;
        $threw = false;
        try {
            DB::table(self::TABLE)->insert([
                'operator_id' => 999999,
                'user_id' => $userId,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'la FK operator_id → operators debe rechazar operator_id inexistentes');
    }

    #[Test]
    public function fk_user_id_enforced(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        $this->insertValidMembership();

        $operatorId = DB::table('operators')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'business_name' => 'Operador orphan test',
            'cuit' => '30-'.random_int(10000000, 99999999).'-1',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert([
                'operator_id' => $operatorId,
                'user_id' => 999999,
                'joined_at' => now(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'la FK user_id → users debe rechazar user_id inexistentes');
    }

    #[Test]
    public function status_defaults_to_active(): void
    {
        [$operatorId, $userId] = $this->seedOperatorAndUser();
        $this->insertValidMembership(['operator_id' => $operatorId, 'user_id' => $userId]);

        $row = DB::table(self::TABLE)
            ->where('operator_id', $operatorId)
            ->where('user_id', $userId)
            ->first();

        $this->assertNotNull($row);
        $this->assertSame('active', $row->status, 'status debe defaultear a active');
    }

    #[Test]
    public function status_rejects_invalid_value_on_mysql(): void
    {
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->markTestSkipped('La restricción del set de enum solo la aplica MySQL.');
        }

        // Baseline para forzar RED por "no such table" si la migración no existe.
        $this->insertValidMembership();

        [$opId, $userId] = $this->seedOperatorAndUser();
        $threw = false;
        try {
            DB::table(self::TABLE)->insert([
                'operator_id' => $opId,
                'user_id' => $userId,
                'joined_at' => now(),
                'status' => 'invalid_status',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'status debe rechazar valores fuera del set (active, revoked)');
    }

    #[Test]
    public function joined_at_is_required(): void
    {
        // Baseline con joined_at — en RED truena por tabla ausente y el test falla acá.
        $this->insertValidMembership();

        [$opId, $userId] = $this->seedOperatorAndUser();
        $threw = false;
        try {
            // Insertar omitiendo joined_at → debe violar NOT NULL.
            DB::table(self::TABLE)->insert([
                'operator_id' => $opId,
                'user_id' => $userId,
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'joined_at debe ser NOT NULL');
    }

    #[Test]
    public function cascade_on_delete_user_removes_membership(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        [$operatorId, $userId] = $this->seedOperatorAndUser();
        $this->insertValidMembership(['operator_id' => $operatorId, 'user_id' => $userId]);

        // Sanity: la fila existe.
        $this->assertSame(
            1,
            DB::table(self::TABLE)->where('operator_id', $operatorId)->where('user_id', $userId)->count(),
            'la membresía debe existir antes del delete'
        );

        // DELETE físico del user (DB::table evita SoftDeletes de Eloquent).
        DB::table('users')->where('id', $userId)->delete();

        $this->assertSame(
            0,
            DB::table(self::TABLE)->where('user_id', $userId)->count(),
            'borrar físicamente un user debe cascadear sobre operator_user'
        );
    }

    #[Test]
    public function cascade_on_delete_operator_removes_membership(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        [$operatorId, $userId] = $this->seedOperatorAndUser();
        $this->insertValidMembership(['operator_id' => $operatorId, 'user_id' => $userId]);

        $this->assertSame(
            1,
            DB::table(self::TABLE)->where('operator_id', $operatorId)->where('user_id', $userId)->count(),
            'la membresía debe existir antes del delete'
        );

        // DELETE físico del operator (operators no usa SoftDeletes).
        DB::table('operators')->where('id', $operatorId)->delete();

        $this->assertSame(
            0,
            DB::table(self::TABLE)->where('operator_id', $operatorId)->count(),
            'borrar físicamente un operator debe cascadear sobre operator_user'
        );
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

        $this->assertNotNull($table, 'operator_user no encontrada en information_schema');
        $this->assertSame('InnoDB', $table->ENGINE, 'el motor debe ser InnoDB');
        $this->assertStringStartsWith('utf8mb4', $table->TABLE_COLLATION, 'el charset debe ser utf8mb4');
    }
}
