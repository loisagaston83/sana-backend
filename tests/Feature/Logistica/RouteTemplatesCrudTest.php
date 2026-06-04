<?php

namespace Tests\Feature\Logistica;

use App\Auth\Permissions;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Plant;
use App\Models\RouteTemplate;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * CRUD de plantillas de ruta (SANA-3, US2). Cubre alta con paradas, validación de
 * recurrencia, aislamiento multi-tenant, edición, baja, sync de paradas y permisos.
 */
class RouteTemplatesCrudTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private const PERMS = [
        Permissions::ROUTE_TEMPLATE_VIEW,
        Permissions::ROUTE_TEMPLATE_CREATE,
        Permissions::ROUTE_TEMPLATE_UPDATE,
        Permissions::ROUTE_TEMPLATE_DELETE,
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
    public function store_crea_plantilla_con_paradas(): void
    {
        [$op, $admin, $plant] = $this->context();
        $suc = $this->sucursal($op);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/route-templates', [
            'name' => 'Ruta Norte Lunes',
            'plant_uuid' => $plant->uuid,
            'recurrence' => ['freq' => 'weekly', 'days_of_week' => [1, 3, 5]],
            'stops' => [['sucursal_uuid' => $suc->uuid, 'sequence_order' => 1]],
        ], $this->header($op))
            ->assertCreated()
            ->assertJsonPath('data.active', true)
            ->assertJsonCount(1, 'data.stops');

        $this->assertDatabaseHas('route_templates', ['operator_id' => $op->id, 'name' => 'Ruta Norte Lunes']);
    }

    #[Test]
    public function store_rechaza_recurrencia_invalida(): void
    {
        [$op, $admin, $plant] = $this->context();

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/route-templates', [
            'name' => 'Mala',
            'plant_uuid' => $plant->uuid,
            'recurrence' => ['freq' => 'monthly', 'days_of_week' => [9]],
        ], $this->header($op))
            ->assertStatus(422);
    }

    #[Test]
    public function index_aisla_por_tenant(): void
    {
        [$op, $admin, $plant] = $this->context();
        RouteTemplate::factory()->inPlant($plant)->create();

        $opB = $this->createOperator('Operador B');
        $plantB = Plant::factory()->create(['operator_id' => $opB->id]);
        RouteTemplate::factory()->inPlant($plantB)->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/route-templates', $this->header($op))
            ->assertOk()
            ->assertJsonCount(1, 'data');
    }

    #[Test]
    public function update_edita_plantilla(): void
    {
        [$op, $admin, $plant] = $this->context();
        $template = RouteTemplate::factory()->inPlant($plant)->create(['name' => 'Vieja']);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/route-templates/{$template->uuid}", ['name' => 'Nueva'], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.name', 'Nueva');
    }

    #[Test]
    public function update_stops_reemplaza_paradas(): void
    {
        [$op, $admin, $plant] = $this->context();
        $template = RouteTemplate::factory()->inPlant($plant)->create();
        $suc1 = $this->sucursal($op);
        $suc2 = $this->sucursal($op);

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/route-templates/{$template->uuid}/stops", [
                'stops' => [
                    ['sucursal_uuid' => $suc1->uuid, 'sequence_order' => 1],
                    ['sucursal_uuid' => $suc2->uuid, 'sequence_order' => 2],
                ],
            ], $this->header($op))
            ->assertOk()
            ->assertJsonCount(2, 'data.stops');
    }

    #[Test]
    public function destroy_baja_plantilla(): void
    {
        [$op, $admin, $plant] = $this->context();
        $template = RouteTemplate::factory()->inPlant($plant)->create();

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/route-templates/{$template->uuid}", [], $this->header($op))
            ->assertOk();

        $this->assertSoftDeleted('route_templates', ['id' => $template->id]);
    }

    #[Test]
    public function index_requiere_permiso(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'Recolector', [Permissions::ROUTE_VIEW_OWN]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/route-templates', $this->header($op))
            ->assertStatus(403);
    }
}
