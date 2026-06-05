<?php

namespace Tests\Feature\Http\Controllers\Api\Trazabilidad;

use App\Auth\Permissions;
use App\Jobs\GenerateTroquelJob;
use App\Models\Generator;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\PickupTag;
use App\Models\Plant;
use App\Models\ResidueType;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * F2 — POST /api/v1/pickups (SANA-4, US2). Sync idempotente de un pickup completado:
 * crea (201), reenvío del mismo uuid (200, sin duplicar), inmutabilidad (409),
 * etiqueta usada (422), CAA vencido (422) y authZ (pickup.complete). El troquel se
 * difiere al GenerateTroquelJob (Queue::fake → no corre inline).
 */
class PickupSyncControllerTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid];
    }

    /** @return array{op: Operator, user: User, route: Route, sucursal: GeneratorSucursal, responsible: GeneratorResponsible, tag: PickupTag, residueType: ResidueType, generator: Generator} */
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
        $responsible = GeneratorResponsible::factory()->create(['sucursal_id' => $sucursal->id]);
        $tag = PickupTag::factory()->forOperator($op)->create(['code' => 'OP-A-0001']);
        $residueType = ResidueType::factory()->create(['code' => 'A']);

        return compact('op', 'user', 'route', 'sucursal', 'responsible', 'tag', 'residueType', 'generator');
    }

    /** @param array<string, mixed> $ctx */
    private function payload(array $ctx, ?string $uuid = null, ?string $completedAt = null): array
    {
        return [
            'uuid' => $uuid ?? (string) Str::uuid(),
            'route_uuid' => $ctx['route']->uuid,
            'sucursal_uuid' => $ctx['sucursal']->uuid,
            'responsible_uuid' => $ctx['responsible']->uuid,
            'arrived_at' => now()->subHour()->toIso8601String(),
            'arrived_lat' => -34.6037,
            'arrived_lng' => -58.3816,
            'completed_at' => $completedAt ?? now()->toIso8601String(),
            'completed_lat' => -34.6037,
            'completed_lng' => -58.3816,
            'signature_data' => 'data:image/png;base64,AAAA',
            'tag_code' => $ctx['tag']->code,
            'items' => [
                ['uuid' => (string) Str::uuid(), 'residue_type_uuid' => $ctx['residueType']->uuid, 'bag_count' => 3, 'declared_weight_kg' => 5.5],
            ],
        ];
    }

    #[Test]
    public function crea_un_pickup_completado_y_despacha_el_troquel(): void
    {
        Queue::fake();
        $ctx = $this->context();
        $payload = $this->payload($ctx);

        $this->actingAs($ctx['user'], 'sanctum')
            ->postJson('/api/v1/pickups', $payload, $this->header($ctx['op']))
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'completed')
            ->assertJsonPath('data.code', null); // el TRQ lo asigna el job

        $this->assertDatabaseHas('pickups', ['uuid' => $payload['uuid'], 'status' => 'completed']);
        $this->assertDatabaseHas('pickup_items', ['uuid' => $payload['items'][0]['uuid'], 'bag_count' => 3]);
        $this->assertDatabaseHas('pickup_tags', ['code' => 'OP-A-0001', 'status' => 'used']);
        Queue::assertPushed(GenerateTroquelJob::class);
    }

    #[Test]
    public function reenviar_el_mismo_uuid_es_idempotente_no_duplica(): void
    {
        Queue::fake();
        $ctx = $this->context();
        $payload = $this->payload($ctx);

        $this->actingAs($ctx['user'], 'sanctum')->postJson('/api/v1/pickups', $payload, $this->header($ctx['op']))->assertStatus(201);
        $this->actingAs($ctx['user'], 'sanctum')->postJson('/api/v1/pickups', $payload, $this->header($ctx['op']))->assertStatus(200);

        $this->assertSame(1, Pickup::withoutGlobalScopes()->where('uuid', $payload['uuid'])->count(), '0 duplicados (SC-002)');
    }

    #[Test]
    public function mismo_uuid_con_payload_distinto_es_inmutable_409(): void
    {
        Queue::fake();
        $ctx = $this->context();
        $uuid = (string) Str::uuid();

        $this->actingAs($ctx['user'], 'sanctum')
            ->postJson('/api/v1/pickups', $this->payload($ctx, $uuid, now()->toIso8601String()), $this->header($ctx['op']))
            ->assertStatus(201);

        // Mismo uuid, distinto completed_at → el pickup ya es inmutable.
        $this->actingAs($ctx['user'], 'sanctum')
            ->postJson('/api/v1/pickups', $this->payload($ctx, $uuid, now()->addHour()->toIso8601String()), $this->header($ctx['op']))
            ->assertStatus(409)
            ->assertJsonPath('code', 'pickup.immutable');
    }

    #[Test]
    public function etiqueta_ya_usada_devuelve_422_tag_used(): void
    {
        Queue::fake();
        $ctx = $this->context();
        $ctx['tag']->forceFill(['status' => PickupTag::STATUS_USED])->save();

        $this->actingAs($ctx['user'], 'sanctum')
            ->postJson('/api/v1/pickups', $this->payload($ctx), $this->header($ctx['op']))
            ->assertStatus(422)
            ->assertJsonPath('code', 'pickup.tag_used');
    }

    #[Test]
    public function caa_vencido_del_generador_devuelve_422(): void
    {
        Queue::fake();
        $ctx = $this->context();
        $ctx['generator']->forceFill(['caa_expires_at' => now()->subDay()->toDateString()])->save();

        $this->actingAs($ctx['user'], 'sanctum')
            ->postJson('/api/v1/pickups', $this->payload($ctx), $this->header($ctx['op']))
            ->assertStatus(422)
            ->assertJsonPath('code', 'pickup.caa_expired');
    }

    #[Test]
    public function requiere_permiso_pickup_complete(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'sin-permiso', []);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/pickups', [], $this->header($op))
            ->assertForbidden();
    }
}
