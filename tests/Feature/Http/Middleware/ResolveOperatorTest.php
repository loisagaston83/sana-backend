<?php

namespace Tests\Feature\Http\Middleware;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ResolveOperatorTest extends TestCase
{
    use RefreshDatabase;

    private const UUID = 'aaaaaaaa-0000-0000-0000-000000000001';

    protected function setUp(): void
    {
        parent::setUp();

        // `operators` ya la provee la migración real (T01-B); no recrearla acá.
        // `operator_user` se sigue creando ad-hoc porque su migración (T01-F)
        // todavía no existe — deuda conocida para la tabla #5.
        Schema::create('operator_user', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('operator_id');
            $table->unsignedBigInteger('user_id');
            $table->enum('status', ['active', 'revoked'])->default('active');
            $table->timestamps();
        });

        $this->app['router']->get('/test-operator', fn () => response()->json(['ok' => true]))
            ->middleware('resolve.operator');
    }

    protected function tearDown(): void
    {
        Schema::dropIfExists('operator_user');
        parent::tearDown();
    }

    private function createOperator(): int
    {
        return (int) DB::table('operators')->insertGetId([
            'uuid' => self::UUID,
            'business_name' => 'Test Operator',
            // CUIT sintético solo para satisfacer NOT NULL/unique; no es un CUIT validado.
            'cuit' => '30-71234567-4',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function addMembership(int $userId, int $operatorId, string $status = 'active'): void
    {
        DB::table('operator_user')->insert([
            'operator_id' => $operatorId,
            'user_id' => $userId,
            'status' => $status,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    #[Test]
    public function missing_header_returns_400(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->getJson('/test-operator')
            ->assertStatus(400)
            ->assertJsonFragment(['code' => 'operator_header_missing']);
    }

    #[Test]
    public function unknown_operator_uuid_returns_403(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->withHeader('X-Operator-Id', self::UUID)
            ->getJson('/test-operator')
            ->assertStatus(403)
            ->assertJsonFragment(['code' => 'operator_access_denied']);
    }

    #[Test]
    public function non_member_returns_403(): void
    {
        $user = User::factory()->create();
        $this->createOperator();

        $this->actingAs($user)
            ->withHeader('X-Operator-Id', self::UUID)
            ->getJson('/test-operator')
            ->assertStatus(403)
            ->assertJsonFragment(['code' => 'operator_access_denied']);
    }

    #[Test]
    public function revoked_membership_returns_403(): void
    {
        $user = User::factory()->create();
        $operatorId = $this->createOperator();
        $this->addMembership($user->id, $operatorId, 'revoked');

        $this->actingAs($user)
            ->withHeader('X-Operator-Id', self::UUID)
            ->getJson('/test-operator')
            ->assertStatus(403)
            ->assertJsonFragment(['code' => 'operator_access_denied']);
    }

    #[Test]
    public function active_member_resolves_and_binds_operator(): void
    {
        $user = User::factory()->create();
        $operatorId = $this->createOperator();
        $this->addMembership($user->id, $operatorId);

        $this->actingAs($user)
            ->withHeader('X-Operator-Id', self::UUID)
            ->getJson('/test-operator')
            ->assertStatus(200);

        $bound = app(Operator::class);
        $this->assertNotNull($bound);
        $this->assertSame($operatorId, (int) $bound->id);
    }
}
