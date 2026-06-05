<?php

namespace Tests\Feature\Logistica;

use App\Auth\Permissions;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\PickupItem;
use App\Models\Plant;
use App\Models\ResidueType;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Progreso del chofer en una ruta (SANA-4) tal como lo ve el Administrativo: el detalle
 * (GET /routes/{uuid}) expone el agregado `progress` + el `pickup` por parada, y el
 * índice (GET /routes) expone el agregado para el listado. Una parada "resuelta" es la
 * completada o la cancelada; el resto queda pendiente.
 */
class RouteProgressTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    /** @return array{0: Operator, 1: User, 2: Plant} */
    private function context(): array
    {
        $op = $this->createOperator('Operador A');
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, 'admin', [Permissions::ROUTE_VIEW]);
        $plant = Plant::factory()->create(['operator_id' => $op->id]);

        return [$op, $admin, $plant];
    }

    private function sucursal(Operator $op): GeneratorSucursal
    {
        $generator = Generator::factory()->forOperator($op)->create();

        return GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
    }

    #[Test]
    public function el_detalle_expone_progreso_agregado_y_pickup_por_parada(): void
    {
        [$op, $admin, $plant] = $this->context();
        $route = Route::factory()->inPlant($plant)->inProgress()->create();

        // 3 paradas; una recolectada, una cancelada, una pendiente.
        $sucA = $this->sucursal($op);
        $sucB = $this->sucursal($op);
        $sucC = $this->sucursal($op);
        RouteStop::factory()->forRoute($route)->atSucursal($sucA)->create(['sequence_order' => 1]);
        RouteStop::factory()->forRoute($route)->atSucursal($sucB)->create(['sequence_order' => 2]);
        RouteStop::factory()->forRoute($route)->atSucursal($sucC)->create(['sequence_order' => 3]);

        $completedPickup = Pickup::factory()->forRoute($route)->inSucursal($sucA)->completed()->create();
        $residueType = ResidueType::factory()->create();
        PickupItem::factory()->forPickup($completedPickup)->ofResidueType($residueType)
            ->create(['bag_count' => 3, 'declared_weight_kg' => 10.50]);
        PickupItem::factory()->forPickup($completedPickup)->ofResidueType($residueType)
            ->create(['bag_count' => 2, 'declared_weight_kg' => 5.25]);

        Pickup::factory()->forRoute($route)->inSucursal($sucB)->cancelled('sucursal_closed')->create();

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/routes/{$route->uuid}", ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()
            ->assertJsonPath('data.progress.total', 3)
            ->assertJsonPath('data.progress.completed', 1)
            ->assertJsonPath('data.progress.cancelled', 1)
            ->assertJsonPath('data.progress.done', 2)
            ->assertJsonPath('data.progress.pending', 1)
            ->assertJsonPath('data.progress.percent', 67);

        // Parada 1: recolectada, con peso/bolsas agregados de sus ítems.
        $response->assertJsonPath('data.stops.0.pickup.status', 'completed')
            ->assertJsonPath('data.stops.0.pickup.bag_count', 5)
            ->assertJsonPath('data.stops.0.pickup.declared_weight_kg', 15.75);

        // Parada 2: cancelada con su motivo. Parada 3: sin pickup (pendiente).
        $response->assertJsonPath('data.stops.1.pickup.status', 'cancelled')
            ->assertJsonPath('data.stops.1.pickup.cancellation_reason', 'sucursal_closed')
            ->assertJsonPath('data.stops.2.pickup', null);
    }

    #[Test]
    public function el_listado_expone_el_progreso_agregado(): void
    {
        [$op, $admin, $plant] = $this->context();
        $route = Route::factory()->inPlant($plant)->inProgress()->create();

        $sucA = $this->sucursal($op);
        $sucB = $this->sucursal($op);
        RouteStop::factory()->forRoute($route)->atSucursal($sucA)->create(['sequence_order' => 1]);
        RouteStop::factory()->forRoute($route)->atSucursal($sucB)->create(['sequence_order' => 2]);

        Pickup::factory()->forRoute($route)->inSucursal($sucA)->completed()->create();

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/routes', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()
            ->assertJsonPath('data.0.progress.total', 2)
            ->assertJsonPath('data.0.progress.completed', 1)
            ->assertJsonPath('data.0.progress.done', 1)
            ->assertJsonPath('data.0.progress.pending', 1)
            ->assertJsonPath('data.0.progress.percent', 50);
    }

    #[Test]
    public function una_parada_con_varios_pickups_cuenta_una_sola_vez(): void
    {
        // Regresión: el progreso mide PARADAS resueltas, no pickups crudos. Una parada con
        // 2 pickups completados (recaptura) cuenta como 1 completada, no 2 (done <= total).
        [$op, $admin, $plant] = $this->context();
        $route = Route::factory()->inPlant($plant)->inProgress()->create();

        $suc = $this->sucursal($op);
        RouteStop::factory()->forRoute($route)->atSucursal($suc)->create(['sequence_order' => 1]);

        Pickup::factory()->forRoute($route)->inSucursal($suc)->completed()->create();
        Pickup::factory()->forRoute($route)->inSucursal($suc)->completed()->create();

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/routes/{$route->uuid}", ['X-Operator-Id' => $op->uuid])
            ->assertOk()
            ->assertJsonPath('data.progress.total', 1)
            ->assertJsonPath('data.progress.completed', 1)
            ->assertJsonPath('data.progress.done', 1)
            ->assertJsonPath('data.progress.percent', 100);

        // El listado reporta lo mismo (mismo helper).
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/routes', ['X-Operator-Id' => $op->uuid])
            ->assertOk()
            ->assertJsonPath('data.0.progress.completed', 1)
            ->assertJsonPath('data.0.progress.total', 1);
    }

    #[Test]
    public function ruta_en_draft_sin_pickups_reporta_progreso_en_cero(): void
    {
        [$op, $admin, $plant] = $this->context();
        $route = Route::factory()->inPlant($plant)->create();
        $suc = $this->sucursal($op);
        RouteStop::factory()->forRoute($route)->atSucursal($suc)->create(['sequence_order' => 1]);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/routes/{$route->uuid}", ['X-Operator-Id' => $op->uuid])
            ->assertOk()
            ->assertJsonPath('data.progress.total', 1)
            ->assertJsonPath('data.progress.done', 0)
            ->assertJsonPath('data.progress.percent', 0);
    }
}
