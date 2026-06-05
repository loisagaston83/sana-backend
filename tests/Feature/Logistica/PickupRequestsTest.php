<?php

namespace Tests\Feature\Logistica;

use App\Auth\Permissions;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\PickupRequest;
use App\Models\Plant;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Solicitudes bajo demanda (SANA-3, US4): alta, asignación a ruta, cancelación,
 * estado inválido, aislamiento multi-tenant y permisos.
 */
class PickupRequestsTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private const PERMS = [
        Permissions::PICKUP_REQUEST_VIEW,
        Permissions::PICKUP_REQUEST_CREATE,
        Permissions::PICKUP_REQUEST_UPDATE,
        Permissions::PICKUP_REQUEST_DELETE,
        Permissions::PICKUP_REQUEST_ASSIGN,
        Permissions::PICKUP_REQUEST_CANCEL,
    ];

    /** @return array{0: Operator, 1: User, 2: Plant} */
    private function context(): array
    {
        $op = $this->createOperator('Operador A');
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, 'admin', self::PERMS);
        $plant = Plant::factory()->create(['operator_id' => $op->id]);

        return [$op, $admin, $plant];
    }

    private function sucursal(Operator $op): GeneratorSucursal
    {
        $generator = Generator::factory()->forOperator($op)->create();

        return GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
    }

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid];
    }

    #[Test]
    public function store_crea_solicitud_pending(): void
    {
        [$op, $admin] = $this->context();
        $suc = $this->sucursal($op);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/pickup-requests', [
            'sucursal_uuid' => $suc->uuid,
            'urgency' => 'urgent',
        ], $this->header($op))
            ->assertCreated()
            ->assertJsonPath('data.status', 'pending')
            ->assertJsonPath('data.urgency', 'urgent');
    }

    #[Test]
    public function assign_vincula_a_ruta(): void
    {
        [$op, $admin, $plant] = $this->context();
        $suc = $this->sucursal($op);
        $req = PickupRequest::factory()->atSucursal($suc)->create();
        $route = Route::factory()->inPlant($plant)->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/pickup-requests/{$req->uuid}/assign", ['route_uuid' => $route->uuid], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.status', 'assigned')
            ->assertJsonPath('data.assigned_route_uuid', $route->uuid);
    }

    #[Test]
    public function assign_rechaza_si_no_esta_pending(): void
    {
        [$op, $admin, $plant] = $this->context();
        $suc = $this->sucursal($op);
        $req = PickupRequest::factory()->atSucursal($suc)->create();
        $req->forceFill(['status' => 'cancelled'])->save();
        $route = Route::factory()->inPlant($plant)->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/pickup-requests/{$req->uuid}/assign", ['route_uuid' => $route->uuid], $this->header($op))
            ->assertStatus(409)
            ->assertJsonPath('code', 'pickup_request.invalid_state');
    }

    #[Test]
    public function cancel_cancela_solicitud(): void
    {
        [$op, $admin] = $this->context();
        $suc = $this->sucursal($op);
        $req = PickupRequest::factory()->atSucursal($suc)->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/pickup-requests/{$req->uuid}/cancel", [], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.status', 'cancelled');
    }

    #[Test]
    public function update_edita_solicitud_pending(): void
    {
        [$op, $admin] = $this->context();
        $suc = $this->sucursal($op);
        $req = PickupRequest::factory()->atSucursal($suc)->create(['urgency' => 'normal']);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/pickup-requests/{$req->uuid}", [
                'urgency' => 'urgent',
                'notes' => 'Reprogramar para la tarde',
            ], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.urgency', 'urgent')
            ->assertJsonPath('data.notes', 'Reprogramar para la tarde');
    }

    #[Test]
    public function update_rechaza_si_no_esta_pending(): void
    {
        [$op, $admin] = $this->context();
        $suc = $this->sucursal($op);
        $req = PickupRequest::factory()->atSucursal($suc)->create();
        $req->forceFill(['status' => 'assigned'])->save();

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/pickup-requests/{$req->uuid}", ['urgency' => 'urgent'], $this->header($op))
            ->assertStatus(409)
            ->assertJsonPath('code', 'pickup_request.invalid_state');
    }

    #[Test]
    public function destroy_elimina_solicitud_pending(): void
    {
        [$op, $admin] = $this->context();
        $suc = $this->sucursal($op);
        $req = PickupRequest::factory()->atSucursal($suc)->create();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/pickup-requests/{$req->uuid}", [], $this->header($op))
            ->assertNoContent();

        $this->assertSoftDeleted('pickup_requests', ['id' => $req->id]);
    }

    #[Test]
    public function destroy_rechaza_si_no_esta_pending(): void
    {
        [$op, $admin] = $this->context();
        $suc = $this->sucursal($op);
        $req = PickupRequest::factory()->atSucursal($suc)->create();
        $req->forceFill(['status' => 'cancelled'])->save();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/pickup-requests/{$req->uuid}", [], $this->header($op))
            ->assertStatus(409)
            ->assertJsonPath('code', 'pickup_request.invalid_state');
    }

    #[Test]
    public function store_rechaza_sucursal_de_otro_operador(): void
    {
        [$op, $admin] = $this->context();
        $opB = $this->createOperator('Operador B');
        $sucB = $this->sucursal($opB);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/pickup-requests', [
            'sucursal_uuid' => $sucB->uuid,
        ], $this->header($op))->assertStatus(422);
    }

    #[Test]
    public function index_requiere_permiso(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'Recolector', [Permissions::ROUTE_VIEW_OWN]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/pickup-requests', $this->header($op))
            ->assertStatus(403);
    }
}
