<?php

namespace Tests\Feature\Http\Controllers\Api\Trazabilidad;

use App\Auth\Permissions;
use App\Jobs\GenerateCorrectionPdfJob;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\PickupCorrection;
use App\Models\Plant;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * F4 — correcciones post-firma (SANA-4, US5). POST /pickups/{uuid}/corrections (crea
 * pending) y POST /pickup-corrections/{uuid}/approve (decide). Cubre la segregación de
 * funciones (aprobador ≠ solicitante → 409), el estado inválido (→ 409), la
 * inmutabilidad del original y la authZ.
 */
class PickupCorrectionControllerTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid, 'Accept' => 'application/json'];
    }

    /** @return array{op: Operator, requester: User, approver: User, pickup: Pickup} */
    private function context(): array
    {
        $op = $this->createOperator('Operador A');

        // Dos Administrativos con AMBOS permisos (como el rol Administrativo real).
        $perms = [Permissions::PICKUP_CORRECTION_CREATE, Permissions::PICKUP_CORRECTION_APPROVE];
        $requester = User::factory()->create();
        $this->addMembership($requester, $op, 'active');
        $this->assignRoleInOperator($requester, $op, 'admin', $perms);
        $approver = User::factory()->create();
        $this->addMembership($approver, $op, 'active');
        $this->assignRoleInOperator($approver, $op, 'admin', $perms);

        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        $route = Route::factory()->inPlant($plant)->published()->create(['scheduled_at' => now()->toDateString()]);
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);

        $this->app->instance(Operator::class, $op);
        $pickup = Pickup::factory()->forRoute($route)->inSucursal($sucursal)->completed()->create();
        $this->app->forgetInstance(Operator::class);

        return compact('op', 'requester', 'approver', 'pickup');
    }

    private function correctionPayload(): array
    {
        return ['field_corrected' => 'declared_weight_kg', 'old_value' => '10.00', 'new_value' => '12.50', 'reason' => 'Pesaje corregido'];
    }

    private function createCorrection(array $ctx): string
    {
        $resp = $this->actingAs($ctx['requester'], 'sanctum')
            ->postJson("/api/v1/pickups/{$ctx['pickup']->uuid}/corrections", $this->correctionPayload(), $this->header($ctx['op']))
            ->assertStatus(201)
            ->assertJsonPath('data.status', 'pending');

        return $resp->json('data.uuid');
    }

    #[Test]
    public function registra_y_aprueba_con_otro_usuario_y_genera_pdf_hijo(): void
    {
        Queue::fake();
        $ctx = $this->context();
        $uuid = $this->createCorrection($ctx);

        $this->actingAs($ctx['approver'], 'sanctum')
            ->postJson("/api/v1/pickup-corrections/{$uuid}/approve", ['decision' => 'approved'], $this->header($ctx['op']))
            ->assertOk()
            ->assertJsonPath('data.status', 'approved')
            ->assertJsonPath('data.uuid', $uuid);

        Queue::assertPushed(GenerateCorrectionPdfJob::class);

        // El original permanece inmutable (Art. V).
        $this->assertSame(Pickup::STATUS_COMPLETED, $ctx['pickup']->fresh()->status);
    }

    #[Test]
    public function aprobar_la_misma_persona_que_la_registro_devuelve_409(): void
    {
        Queue::fake();
        $ctx = $this->context();
        $uuid = $this->createCorrection($ctx);

        // El MISMO usuario que la registró intenta aprobarla → segregación de funciones.
        $this->actingAs($ctx['requester'], 'sanctum')
            ->postJson("/api/v1/pickup-corrections/{$uuid}/approve", ['decision' => 'approved'], $this->header($ctx['op']))
            ->assertStatus(409)
            ->assertJsonPath('code', 'correction.same_user');

        Queue::assertNothingPushed();
    }

    #[Test]
    public function aprobar_una_correccion_no_pendiente_devuelve_409(): void
    {
        Queue::fake();
        $ctx = $this->context();
        $uuid = $this->createCorrection($ctx);

        $this->actingAs($ctx['approver'], 'sanctum')
            ->postJson("/api/v1/pickup-corrections/{$uuid}/approve", ['decision' => 'approved'], $this->header($ctx['op']))
            ->assertOk();

        // Segunda decisión sobre la misma corrección (ya approved) → invalid_state.
        $this->actingAs($ctx['approver'], 'sanctum')
            ->postJson("/api/v1/pickup-corrections/{$uuid}/approve", ['decision' => 'rejected'], $this->header($ctx['op']))
            ->assertStatus(409)
            ->assertJsonPath('code', 'correction.invalid_state');
    }

    #[Test]
    public function rechazar_no_genera_pdf(): void
    {
        Queue::fake();
        $ctx = $this->context();
        $uuid = $this->createCorrection($ctx);

        $this->actingAs($ctx['approver'], 'sanctum')
            ->postJson("/api/v1/pickup-corrections/{$uuid}/approve", ['decision' => 'rejected'], $this->header($ctx['op']))
            ->assertOk()
            ->assertJsonPath('data.status', 'rejected');

        Queue::assertNothingPushed();
    }

    #[Test]
    public function cadena_una_segunda_correccion_se_registra_y_aprueba_sin_tocar_el_original(): void
    {
        Queue::fake();
        $ctx = $this->context();

        $first = $this->createCorrection($ctx);
        $this->actingAs($ctx['approver'], 'sanctum')->postJson("/api/v1/pickup-corrections/{$first}/approve", ['decision' => 'approved'], $this->header($ctx['op']))->assertOk();

        $second = $this->createCorrection($ctx);
        $this->actingAs($ctx['approver'], 'sanctum')->postJson("/api/v1/pickup-corrections/{$second}/approve", ['decision' => 'approved'], $this->header($ctx['op']))->assertOk();

        $this->assertSame(2, PickupCorrection::where('pickup_id', $ctx['pickup']->id)->count());
        $this->assertSame(Pickup::STATUS_COMPLETED, $ctx['pickup']->fresh()->status, 'el original sigue inmutable tras la cadena');
    }

    #[Test]
    public function crear_requiere_permiso_pickup_correction_create(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'sin-permiso', []);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/v1/pickups/'.Str::uuid().'/corrections', $this->correctionPayload(), $this->header($op))
            ->assertForbidden();
    }
}
