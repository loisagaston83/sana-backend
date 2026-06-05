<?php

namespace Tests\Feature\Trazabilidad;

use App\Auth\Permissions;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\Plant;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Descarga del PDF del troquel desde el panel del Administrativo (SANA-4 F5). authZ via
 * can:route.view. El PDF se streamea desde el disco (path en troquel_pdf_url); 404 si todavía
 * no se emitió; aislamiento multi-tenant por el global scope del Pickup.
 */
class TroquelDownloadTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    /** @return array{0: Operator, 1: User} */
    private function context(array $perms = [Permissions::ROUTE_VIEW]): array
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'admin', $perms);

        return [$op, $user];
    }

    private function completedPickup(Operator $op): Pickup
    {
        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        $route = Route::factory()->inPlant($plant)->create();
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);

        return Pickup::factory()->forRoute($route)->inSucursal($sucursal)->completed()->create();
    }

    private function withTroquel(Pickup $pickup, string $bytes = '%PDF-1.4 fake'): Pickup
    {
        $path = 'troqueles/TRQ-260605-0001.pdf';
        Storage::put($path, $bytes);
        $pickup->forceFill(['code' => 'TRQ-260605-0001', 'troquel_pdf_url' => $path])->save();

        return $pickup;
    }

    #[Test]
    public function descarga_el_pdf_del_troquel_emitido(): void
    {
        Storage::fake();
        [$op, $user] = $this->context();
        $pickup = $this->withTroquel($this->completedPickup($op));

        $response = $this->actingAs($user, 'sanctum')
            ->get("/api/v1/pickups/{$pickup->uuid}/troquel", ['X-Operator-Id' => $op->uuid]);

        $response->assertOk();
        $this->assertSame('%PDF-1.4 fake', $response->streamedContent());
    }

    #[Test]
    public function pickup_sin_troquel_emitido_devuelve_404(): void
    {
        Storage::fake();
        [$op, $user] = $this->context();
        $pickup = $this->completedPickup($op); // sin troquel_pdf_url

        $this->actingAs($user, 'sanctum')
            ->get("/api/v1/pickups/{$pickup->uuid}/troquel", ['X-Operator-Id' => $op->uuid])
            ->assertStatus(404);
    }

    #[Test]
    public function aislamiento_multitenant_no_descarga_troquel_de_otro_operador(): void
    {
        Storage::fake();
        $opB = $this->createOperator('Operador B');
        $pickupB = $this->withTroquel($this->completedPickup($opB));

        [$op, $user] = $this->context();

        $this->actingAs($user, 'sanctum')
            ->get("/api/v1/pickups/{$pickupB->uuid}/troquel", ['X-Operator-Id' => $op->uuid])
            ->assertStatus(404);
    }

    #[Test]
    public function requiere_permiso_route_view(): void
    {
        Storage::fake();
        [$op, $user] = $this->context([Permissions::PICKUP_COMPLETE]); // sin route.view
        $pickup = $this->withTroquel($this->completedPickup($op));

        $this->actingAs($user, 'sanctum')
            ->get("/api/v1/pickups/{$pickup->uuid}/troquel", ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }
}
