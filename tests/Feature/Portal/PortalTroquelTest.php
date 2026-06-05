<?php

namespace Tests\Feature\Portal;

use App\Auth\Permissions;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\PickupItem;
use App\Models\Plant;
use App\Models\ResidueType;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Portal del Generador (SANA-9). El cliente ve y descarga SOLO sus troqueles. authZ via
 * can:troquel.view; el scoping al generador del usuario (pivote generator_user) impide ver
 * troqueles de otros clientes del mismo operador.
 */
class PortalTroquelTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid];
    }

    /** Crea un Pickup completado para un generador (con ítems y, opcional, troquel emitido). */
    private function completedPickup(Operator $op, Generator $generator, bool $withTroquel = false): Pickup
    {
        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        $route = Route::factory()->inPlant($plant)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
        $pickup = Pickup::factory()->forRoute($route)->inSucursal($sucursal)->completed()->create();

        $rt = ResidueType::factory()->create();
        PickupItem::factory()->forPickup($pickup)->ofResidueType($rt)
            ->create(['bag_count' => 2, 'declared_weight_kg' => 100.00]);

        if ($withTroquel) {
            $path = "troqueles/{$pickup->uuid}.pdf";
            Storage::put($path, '%PDF-1.4 fake');
            $pickup->forceFill(['code' => 'TRQ-260605-0001', 'troquel_pdf_url' => $path])->save();
        }

        return $pickup;
    }

    /** Usuario Generador del operador, vinculado a $generator vía el pivote. */
    private function generadorUser(Operator $op, Generator $generator): User
    {
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'Generador', [Permissions::TROQUEL_VIEW]);
        $user->generators()->attach($generator->id);

        return $user;
    }

    #[Test]
    public function el_portal_lista_solo_los_troqueles_del_generador_del_usuario(): void
    {
        $op = $this->createOperator('Operador A');
        $miGenerador = Generator::factory()->forOperator($op)->create();
        $otroGenerador = Generator::factory()->forOperator($op)->create(); // mismo operador, otro cliente

        $pickupMio = $this->completedPickup($op, $miGenerador);
        $this->completedPickup($op, $otroGenerador); // NO debe verse

        $user = $this->generadorUser($op, $miGenerador);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/portal/troqueles', $this->header($op));

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.pickup_uuid', $pickupMio->uuid);
    }

    #[Test]
    public function descarga_el_troquel_de_su_generador(): void
    {
        Storage::fake();
        $op = $this->createOperator('Operador A');
        $generador = Generator::factory()->forOperator($op)->create();
        $pickup = $this->completedPickup($op, $generador, withTroquel: true);
        $user = $this->generadorUser($op, $generador);

        $response = $this->actingAs($user, 'sanctum')
            ->get("/api/v1/portal/troqueles/{$pickup->uuid}/download", $this->header($op));

        $response->assertOk();
        $this->assertSame('%PDF-1.4 fake', $response->streamedContent());
    }

    #[Test]
    public function no_descarga_el_troquel_de_otro_generador_del_mismo_operador(): void
    {
        Storage::fake();
        $op = $this->createOperator('Operador A');
        $miGenerador = Generator::factory()->forOperator($op)->create();
        $otroGenerador = Generator::factory()->forOperator($op)->create();
        $pickupAjeno = $this->completedPickup($op, $otroGenerador, withTroquel: true);

        $user = $this->generadorUser($op, $miGenerador);

        $this->actingAs($user, 'sanctum')
            ->get("/api/v1/portal/troqueles/{$pickupAjeno->uuid}/download", $this->header($op))
            ->assertStatus(404);
    }

    #[Test]
    public function troquel_no_emitido_devuelve_404(): void
    {
        Storage::fake();
        $op = $this->createOperator('Operador A');
        $generador = Generator::factory()->forOperator($op)->create();
        $pickup = $this->completedPickup($op, $generador); // sin troquel

        $user = $this->generadorUser($op, $generador);

        $this->actingAs($user, 'sanctum')
            ->get("/api/v1/portal/troqueles/{$pickup->uuid}/download", $this->header($op))
            ->assertStatus(404);
    }

    #[Test]
    public function requiere_permiso_troquel_view(): void
    {
        $op = $this->createOperator('Operador A');
        $generador = Generator::factory()->forOperator($op)->create();
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        // Rol sin troquel.view (p. ej. solo route.view_own).
        $this->assignRoleInOperator($user, $op, 'OtroRol', [Permissions::ROUTE_VIEW_OWN]);
        $user->generators()->attach($generador->id);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/portal/troqueles', $this->header($op))
            ->assertStatus(403);
    }
}
