<?php

namespace Tests\Feature\Http\Controllers\Api\Trazabilidad;

use App\Auth\Permissions;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\Plant;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * F2b — POST /api/v1/pickups/{uuid}/cancel (SANA-4, US4). Cancela una parada con
 * motivo: queda cancelled, sin troquel; motivo inválido → 422; cancelar un completado
 * → 409 pickup.immutable; idempotente por uuid.
 */
class PickupCancelTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid, 'Accept' => 'application/json'];
    }

    /** @return array{op: Operator, user: User, route: Route, sucursal: GeneratorSucursal} */
    private function context(): array
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'recolector', [Permissions::PICKUP_COMPLETE]);

        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        $route = Route::factory()->inPlant($plant)->published()->create(['scheduled_at' => now()->toDateString()]);
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);

        return compact('op', 'user', 'route', 'sucursal');
    }

    /** @param array<string, mixed> $ctx */
    private function payload(array $ctx, string $reason = 'sucursal_closed'): array
    {
        return [
            'route_uuid' => $ctx['route']->uuid,
            'sucursal_uuid' => $ctx['sucursal']->uuid,
            'cancellation_reason' => $reason,
            'cancellation_notes' => 'Estaba cerrado',
            'arrived_at' => now()->toIso8601String(),
            'arrived_lat' => -34.6037,
            'arrived_lng' => -58.3816,
        ];
    }

    #[Test]
    public function cancela_una_parada_con_motivo_sin_troquel(): void
    {
        $ctx = $this->context();
        $uuid = (string) Str::uuid();

        $this->actingAs($ctx['user'], 'sanctum')
            ->postJson("/api/v1/pickups/{$uuid}/cancel", $this->payload($ctx), $this->header($ctx['op']))
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'cancelled')
            ->assertJsonPath('data.code', null)
            ->assertJsonPath('data.cancellation_reason', 'sucursal_closed');

        $this->assertDatabaseHas('pickups', ['uuid' => $uuid, 'status' => 'cancelled', 'code' => null]);
    }

    #[Test]
    public function motivo_invalido_devuelve_422(): void
    {
        $ctx = $this->context();

        $this->actingAs($ctx['user'], 'sanctum')
            ->postJson('/api/v1/pickups/'.Str::uuid().'/cancel', $this->payload($ctx, 'motivo_inexistente'), $this->header($ctx['op']))
            ->assertStatus(422);
    }

    #[Test]
    public function cancelar_un_pickup_ya_completado_devuelve_409(): void
    {
        $ctx = $this->context();
        $uuid = (string) Str::uuid();

        $this->app->instance(Operator::class, $ctx['op']);
        Pickup::factory()->forRoute($ctx['route'])->inSucursal($ctx['sucursal'])->completed()->create(['uuid' => $uuid]);
        $this->app->forgetInstance(Operator::class);

        $this->actingAs($ctx['user'], 'sanctum')
            ->postJson("/api/v1/pickups/{$uuid}/cancel", $this->payload($ctx), $this->header($ctx['op']))
            ->assertStatus(409)
            ->assertJsonPath('code', 'pickup.immutable');
    }

    #[Test]
    public function cancelar_es_idempotente_por_uuid(): void
    {
        $ctx = $this->context();
        $uuid = (string) Str::uuid();

        $this->actingAs($ctx['user'], 'sanctum')->postJson("/api/v1/pickups/{$uuid}/cancel", $this->payload($ctx), $this->header($ctx['op']))->assertStatus(201);
        $this->actingAs($ctx['user'], 'sanctum')->postJson("/api/v1/pickups/{$uuid}/cancel", $this->payload($ctx), $this->header($ctx['op']))->assertStatus(200);

        $this->assertSame(1, Pickup::withoutGlobalScopes()->where('uuid', $uuid)->count(), 'no duplica al re-cancelar');
    }

    #[Test]
    public function requiere_permiso_pickup_complete(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'sin-permiso', []);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/pickups/'.Str::uuid().'/cancel', [], $this->header($op))
            ->assertForbidden();
    }
}
