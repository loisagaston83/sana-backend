<?php

namespace Tests\Feature\Models;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Relación N:N User↔Operator vía operator_user (T03 ciclo #3b — ADR-0017 D2).
 *
 * Convención de relaciones (decisión cerrada): la relación "por defecto"
 * devuelve SOLO membresías activas; la variante "all*" devuelve todas
 * (activas + revocadas).
 *   - User::operators() / Operator::users()       → solo status='active'
 *   - User::allOperators() / Operator::allUsers()  → todas
 * Ambas con withPivot('status','joined_at') + withTimestamps.
 *
 * Setup: 1 User, 2 Operators, 2 membresías (A active, B revoked). El conteo de
 * membresías se afirma antes de tocar las relaciones, para que el RED sea
 * "método de relación inexistente" y no "el setup no se armó".
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 */
class UserOperatorRelationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * @return array{0: User, 1: Operator, 2: Operator} [$user, $activo, $revocado]
     */
    private function createUserWithMemberships(): array
    {
        $user = User::factory()->create();

        $activo = Operator::create(['business_name' => 'Operador A', 'cuit' => '30-71230001-0']);
        $revocado = Operator::create(['business_name' => 'Operador B', 'cuit' => '30-71230002-9']);

        DB::table('operator_user')->insert([
            [
                'operator_id' => $activo->id,
                'user_id' => $user->id,
                'joined_at' => now(),
                'status' => 'active',
                'created_at' => now(),
                'updated_at' => now(),
            ],
            [
                'operator_id' => $revocado->id,
                'user_id' => $user->id,
                'joined_at' => now(),
                'status' => 'revoked',
                'created_at' => now(),
                'updated_at' => now(),
            ],
        ]);

        // Sanity: el setup se armó (RED debe ser "relación inexistente", no "setup roto").
        $this->assertDatabaseCount('operator_user', 2);

        return [$user, $activo, $revocado];
    }

    #[Test]
    public function user_operators_devuelve_solo_los_activos(): void
    {
        [$user, $activo, $revocado] = $this->createUserWithMemberships();

        $operators = $user->operators()->get();

        $this->assertCount(1, $operators, 'operators() debe devolver solo membresías activas');
        $this->assertTrue($operators->contains('id', $activo->id), 'debe incluir el operador activo');
        $this->assertFalse($operators->contains('id', $revocado->id), 'NO debe incluir el operador revocado');
    }

    #[Test]
    public function user_all_operators_devuelve_activos_y_revocados(): void
    {
        [$user, $activo, $revocado] = $this->createUserWithMemberships();

        $operators = $user->allOperators()->get();

        $this->assertCount(2, $operators, 'allOperators() debe devolver activas + revocadas');
        $this->assertTrue($operators->contains('id', $activo->id));
        $this->assertTrue($operators->contains('id', $revocado->id));
    }

    #[Test]
    public function el_pivot_expone_status_y_joined_at(): void
    {
        [$user, $activo] = $this->createUserWithMemberships();

        $operator = $user->operators()->first();

        $this->assertNotNull($operator->pivot->status, 'el pivot debe exponer status (withPivot)');
        $this->assertSame('active', $operator->pivot->status);
        $this->assertNotNull($operator->pivot->joined_at, 'el pivot debe exponer joined_at (withPivot)');
    }

    #[Test]
    public function operator_users_devuelve_solo_los_activos(): void
    {
        [$user, $activo, $revocado] = $this->createUserWithMemberships();

        $this->assertCount(1, $activo->users()->get(), 'users() del operador activo debe incluir al user');
        $this->assertTrue($activo->users()->get()->contains('id', $user->id));

        $this->assertCount(0, $revocado->users()->get(), 'users() del operador con membresía revocada NO debe incluir al user');
    }
}
