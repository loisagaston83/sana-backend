<?php

namespace Tests\Feature\Planta;

use App\Auth\Permissions;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\PickupItem;
use App\Models\Plant;
use App\Models\Reception;
use App\Models\ResidueType;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Recepción en planta (SANA-5) bajo auth:sanctum + resolve.operator. Cubre el flujo de dos
 * acciones (abrir + reconciliar), los umbrales de discrepancia (5%/15%), idempotencia por
 * Pickup, inmutabilidad de la reconciliación, aislamiento multi-tenant y permisos. Decisión
 * D-SANA5-1: sin segregación (el mismo Operador abre y reconcilia).
 *
 * Los pesos/porcentajes se verifican contra la DB (decimal) para no depender de cómo
 * json-encodea el entorno los float "redondos" (20.0 vs 20). El status/flag/null vía JSON.
 */
class ReceptionTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private const RECEPTION_PERMS = [Permissions::RECEPTION_CREATE, Permissions::RECEPTION_RECONCILE];

    /** @return array{0: Operator, 1: User, 2: Plant} */
    private function context(array $perms = self::RECEPTION_PERMS): array
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'Operador', $perms);
        $plant = Plant::factory()->create(['operator_id' => $op->id]);

        return [$op, $user, $plant];
    }

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid];
    }

    /** Crea un Pickup completado en el operador, con ítems que suman 100 kg declarados. */
    private function completedPickup(Operator $op): Pickup
    {
        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        $route = Route::factory()->inPlant($plant)->create();
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
        $pickup = Pickup::factory()->forRoute($route)->inSucursal($sucursal)->completed()->create();

        $rt = ResidueType::factory()->create();
        PickupItem::factory()->forPickup($pickup)->ofResidueType($rt)
            ->create(['bag_count' => 3, 'declared_weight_kg' => 60.00]);
        PickupItem::factory()->forPickup($pickup)->ofResidueType($rt)
            ->create(['bag_count' => 2, 'declared_weight_kg' => 40.00]);

        return $pickup;
    }

    private function open(Operator $op, User $user, Pickup $pickup, Plant $plant): string
    {
        $response = $this->actingAs($user, 'sanctum')->postJson('/api/v1/receptions', [
            'pickup_uuid' => $pickup->uuid,
            'plant_uuid' => $plant->uuid,
            'pickup_tag_code' => 'TRQ-260605-0001',
        ], $this->header($op));

        return $response->json('data.uuid');
    }

    #[Test]
    public function abrir_recepcion_de_un_pickup_completado_copia_el_peso_declarado(): void
    {
        [$op, $user, $plant] = $this->context();
        $pickup = $this->completedPickup($op);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/receptions', [
            'pickup_uuid' => $pickup->uuid,
            'plant_uuid' => $plant->uuid,
            'pickup_tag_code' => 'TRQ-260605-0001',
        ], $this->header($op))
            ->assertCreated()
            ->assertJsonPath('data.status', 'open')
            ->assertJsonPath('data.received_weight_kg', null);

        $this->assertDatabaseHas('receptions', [
            'operator_id' => $op->id,
            'pickup_id' => $pickup->id,
            'declared_weight_kg' => 100,
            'received_at' => null,
        ]);
    }

    #[Test]
    public function abrir_recepcion_de_un_pickup_no_completado_devuelve_422(): void
    {
        [$op, $user, $plant] = $this->context();
        // Pickup en estado pending (sin completar): no recibible.
        $otherPlant = Plant::factory()->create(['operator_id' => $op->id]);
        $route = Route::factory()->inPlant($otherPlant)->create();
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
        $pickup = Pickup::factory()->forRoute($route)->inSucursal($sucursal)->create();

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/receptions', [
            'pickup_uuid' => $pickup->uuid,
            'plant_uuid' => $plant->uuid,
            'pickup_tag_code' => 'TRQ-1',
        ], $this->header($op))
            ->assertStatus(422)
            ->assertJsonPath('code', 'reception.pickup_not_completed');
    }

    #[Test]
    public function abrir_es_idempotente_por_pickup(): void
    {
        [$op, $user, $plant] = $this->context();
        $pickup = $this->completedPickup($op);

        $first = $this->open($op, $user, $pickup, $plant);
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/receptions', [
            'pickup_uuid' => $pickup->uuid,
            'plant_uuid' => $plant->uuid,
            'pickup_tag_code' => 'TRQ-260605-0001',
        ], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.uuid', $first);

        $this->assertSame(1, Reception::where('pickup_id', $pickup->id)->count());
    }

    #[Test]
    public function reconciliar_calcula_la_discrepancia_y_no_flaggea_dentro_del_5pct(): void
    {
        [$op, $user, $plant] = $this->context();
        $pickup = $this->completedPickup($op);
        $uuid = $this->open($op, $user, $pickup, $plant);

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/receptions/{$uuid}/reconcile", ['received_weight_kg' => 103], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.status', 'reconciled')
            ->assertJsonPath('data.discrepancy_flagged', false);

        $this->assertDatabaseHas('receptions', [
            'uuid' => $uuid,
            'received_weight_kg' => 103,
            'discrepancy_pct' => 3,
            'discrepancy_flagged' => false,
            'received_by_user_id' => $user->id,
        ]);
    }

    #[Test]
    public function discrepancia_entre_5_y_15_pct_flaggea_sin_exigir_nota(): void
    {
        [$op, $user, $plant] = $this->context();
        $pickup = $this->completedPickup($op);
        $uuid = $this->open($op, $user, $pickup, $plant);

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/receptions/{$uuid}/reconcile", ['received_weight_kg' => 110], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.discrepancy_flagged', true);

        $this->assertDatabaseHas('receptions', ['uuid' => $uuid, 'discrepancy_pct' => 10, 'discrepancy_flagged' => true]);
    }

    #[Test]
    public function discrepancia_mayor_a_15pct_exige_nota(): void
    {
        [$op, $user, $plant] = $this->context();
        $pickup = $this->completedPickup($op);
        $uuid = $this->open($op, $user, $pickup, $plant);

        // Sin nota: 422.
        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/receptions/{$uuid}/reconcile", ['received_weight_kg' => 120], $this->header($op))
            ->assertStatus(422)
            ->assertJsonPath('code', 'reception.notes_required');

        // Con nota: ok, flaggeada, discrepancia signed positiva.
        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/receptions/{$uuid}/reconcile", [
                'received_weight_kg' => 120,
                'discrepancy_notes' => 'Pesó más de lo declarado, revisar con el chofer.',
            ], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.discrepancy_flagged', true);

        $this->assertDatabaseHas('receptions', ['uuid' => $uuid, 'discrepancy_pct' => 20]);
    }

    #[Test]
    public function reconciliar_una_recepcion_ya_reconciliada_devuelve_409(): void
    {
        [$op, $user, $plant] = $this->context();
        $pickup = $this->completedPickup($op);
        $uuid = $this->open($op, $user, $pickup, $plant);

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/receptions/{$uuid}/reconcile", ['received_weight_kg' => 100], $this->header($op))
            ->assertOk();

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/receptions/{$uuid}/reconcile", ['received_weight_kg' => 100], $this->header($op))
            ->assertStatus(409)
            ->assertJsonPath('code', 'reception.already_reconciled');
    }

    #[Test]
    public function aislamiento_multitenant_no_se_recibe_pickup_de_otro_operador(): void
    {
        // Datos de B PRIMERO (sin request → sin operador bindeado, FK explícita por factory).
        $opB = $this->createOperator('Operador B');
        $pickupB = $this->completedPickup($opB);

        [$op, $user, $plant] = $this->context();

        // El pickup de B no existe en el scope de A → la validación del request lo rechaza.
        $this->actingAs($user, 'sanctum')->postJson('/api/v1/receptions', [
            'pickup_uuid' => $pickupB->uuid,
            'plant_uuid' => $plant->uuid,
            'pickup_tag_code' => 'TRQ-1',
        ], $this->header($op))->assertStatus(422);
    }

    #[Test]
    public function store_requiere_permiso_reception_create(): void
    {
        [$op, $user, $plant] = $this->context([Permissions::RECEPTION_RECONCILE]); // sin create
        $pickup = $this->completedPickup($op);

        $this->actingAs($user, 'sanctum')->postJson('/api/v1/receptions', [
            'pickup_uuid' => $pickup->uuid,
            'plant_uuid' => $plant->uuid,
            'pickup_tag_code' => 'TRQ-1',
        ], $this->header($op))->assertStatus(403);
    }

    #[Test]
    public function reconcile_requiere_permiso_reception_reconcile(): void
    {
        // Usuario con solo create: abre, pero no puede reconciliar.
        [$op, $user, $plant] = $this->context([Permissions::RECEPTION_CREATE]);
        $pickup = $this->completedPickup($op);
        $uuid = $this->open($op, $user, $pickup, $plant);

        $this->actingAs($user, 'sanctum')
            ->patchJson("/api/v1/receptions/{$uuid}/reconcile", ['received_weight_kg' => 100], $this->header($op))
            ->assertStatus(403);
    }

    #[Test]
    public function el_listado_y_el_detalle_aislan_por_tenant(): void
    {
        // Toda la siembra por factory ANTES de cualquier request (sin operador bindeado).
        $opA = $this->createOperator('Operador A');
        $userA = User::factory()->create();
        $this->addMembership($userA, $opA, 'active');
        $this->assignRoleInOperator($userA, $opA, 'Operador', self::RECEPTION_PERMS);

        $pickupA = $this->completedPickup($opA);
        Reception::factory()->forPickup($pickupA)
            ->inPlant(Plant::factory()->create(['operator_id' => $opA->id]))->create();

        $opB = $this->createOperator('Operador B');
        $pickupB = $this->completedPickup($opB);
        $recepcionB = Reception::factory()->forPickup($pickupB)
            ->inPlant(Plant::factory()->create(['operator_id' => $opB->id]))->create();

        $this->actingAs($userA, 'sanctum')
            ->getJson('/api/v1/receptions', $this->header($opA))
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->actingAs($userA, 'sanctum')
            ->getJson("/api/v1/receptions/{$recepcionB->uuid}", $this->header($opA))
            ->assertStatus(404);
    }
}
