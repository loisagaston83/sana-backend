<?php

namespace Tests\Feature\Logistica;

use App\Auth\Permissions;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Plant;
use App\Models\Route;
use App\Models\RouteTemplate;
use App\Models\RouteTemplateStop;
use App\Models\User;
use App\Services\Logistica\RouteMaterializationService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Materialización eager de RouteTemplate (ADR-0030): al crear, reactivar o sumarle
 * paradas a una plantilla, sus rutas del horizonte se generan en el acto vía el
 * endpoint, sin esperar la corrida de routes:materialize. Recurrencia lunes ([1]) y
 * horizonte 14 desde un lunes ⇒ 3 rutas (día 0, 7, 14).
 */
class RouteTemplateEagerMaterializationTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private const PERMS = [
        Permissions::ROUTE_TEMPLATE_VIEW,
        Permissions::ROUTE_TEMPLATE_CREATE,
        Permissions::ROUTE_TEMPLATE_UPDATE,
        Permissions::ROUTE_TEMPLATE_DELETE,
    ];

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-06-15')->startOfWeek()); // un lunes
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow(null);
        parent::tearDown();
    }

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
    public function store_materializa_las_rutas_del_horizonte_en_el_acto(): void
    {
        [$op, $admin, $plant] = $this->context();
        $suc = $this->sucursal($op);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/route-templates', [
            'name' => 'Ruta Norte Lunes',
            'plant_uuid' => $plant->uuid,
            'recurrence' => ['freq' => 'weekly', 'days_of_week' => [1]],
            'stops' => [['sucursal_uuid' => $suc->uuid, 'sequence_order' => 1]],
        ], $this->header($op))->assertCreated();

        $this->assertSame(3, Route::withoutGlobalScope('operator')->count());
        $this->assertDatabaseHas('routes', ['operator_id' => $op->id, 'status' => 'draft']);
        // Una parada copiada por ruta (3 rutas × 1 parada).
        $this->assertDatabaseCount('route_stops', 3);
    }

    #[Test]
    public function reactivar_una_plantilla_materializa_sus_rutas(): void
    {
        [$op, $admin, $plant] = $this->context();
        $template = RouteTemplate::factory()->inPlant($plant)->inactive()->create([
            'recurrence' => ['freq' => 'weekly', 'days_of_week' => [1]],
        ]);
        $suc = $this->sucursal($op);
        RouteTemplateStop::factory()->forTemplate($template)->atSucursal($suc)->create(['sequence_order' => 1]);

        // Inactiva: nada materializado todavía.
        $this->assertSame(0, Route::withoutGlobalScope('operator')->count());

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/route-templates/{$template->uuid}", ['active' => true], $this->header($op))
            ->assertOk();

        $this->assertSame(3, Route::withoutGlobalScope('operator')->where('template_id', $template->id)->count());
    }

    #[Test]
    public function sync_de_paradas_materializa_la_plantilla(): void
    {
        [$op, $admin, $plant] = $this->context();
        // Plantilla activa creada por factory (no pasó por el hook del service) y sin rutas.
        $template = RouteTemplate::factory()->inPlant($plant)->create([
            'recurrence' => ['freq' => 'weekly', 'days_of_week' => [1]],
        ]);
        $suc = $this->sucursal($op);

        $this->assertSame(0, Route::withoutGlobalScope('operator')->count());

        $this->actingAs($admin, 'sanctum')
            ->putJson("/api/v1/route-templates/{$template->uuid}/stops", [
                'stops' => [['sucursal_uuid' => $suc->uuid, 'sequence_order' => 1]],
            ], $this->header($op))
            ->assertOk();

        $this->assertSame(3, Route::withoutGlobalScope('operator')->where('template_id', $template->id)->count());
    }

    #[Test]
    public function store_no_duplica_si_la_materializacion_corre_de_nuevo(): void
    {
        [$op, $admin, $plant] = $this->context();
        $suc = $this->sucursal($op);

        $this->actingAs($admin, 'sanctum')->postJson('/api/v1/route-templates', [
            'name' => 'Ruta Norte Lunes',
            'plant_uuid' => $plant->uuid,
            'recurrence' => ['freq' => 'weekly', 'days_of_week' => [1]],
            'stops' => [['sucursal_uuid' => $suc->uuid, 'sequence_order' => 1]],
        ], $this->header($op))->assertCreated();

        // La corrida del batch sobre las mismas fechas no agrega duplicados (idempotencia).
        app(RouteMaterializationService::class)->materialize();

        $this->assertSame(3, Route::withoutGlobalScope('operator')->count());
    }
}
