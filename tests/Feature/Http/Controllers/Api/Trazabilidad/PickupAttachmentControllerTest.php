<?php

namespace Tests\Feature\Http\Controllers\Api\Trazabilidad;

use App\Auth\Permissions;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\PickupAttachment;
use App\Models\Plant;
use App\Models\Route;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * F2 — POST /api/v1/pickups/{uuid}/attachments (SANA-4, US2). Subida idempotente de la
 * foto del retiro: crea (201), reenvío del mismo uuid (200, sin re-almacenar), pickup
 * inexistente en el operador (404) y authZ (pickup.complete).
 */
class PickupAttachmentControllerTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid, 'Accept' => 'application/json'];
    }

    /** @return array{op: Operator, user: User, pickup: Pickup} */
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

        $this->app->instance(Operator::class, $op);
        $pickup = Pickup::factory()->forRoute($route)->inSucursal($sucursal)->completed()->create();
        $this->app->forgetInstance(Operator::class);

        return compact('op', 'user', 'pickup');
    }

    #[Test]
    public function sube_la_foto_del_retiro(): void
    {
        Storage::fake();
        $ctx = $this->context();
        $uuid = (string) Str::uuid();

        $resp = $this->actingAs($ctx['user'], 'sanctum')->post(
            "/api/v1/pickups/{$ctx['pickup']->uuid}/attachments",
            ['uuid' => $uuid, 'type' => 'bags_photo', 'file' => UploadedFile::fake()->image('foto.jpg')],
            $this->header($ctx['op']),
        );

        $resp->assertStatus(201)
            ->assertJsonPath('data.uuid', $uuid)
            ->assertJsonPath('data.type', 'bags_photo');

        $attachment = PickupAttachment::where('uuid', $uuid)->firstOrFail();
        Storage::assertExists($attachment->file_path);
        $this->assertSame($ctx['pickup']->id, $attachment->pickup_id);
    }

    #[Test]
    public function reenviar_el_mismo_uuid_es_idempotente(): void
    {
        Storage::fake();
        $ctx = $this->context();
        $uuid = (string) Str::uuid();
        $payload = fn () => ['uuid' => $uuid, 'type' => 'bags_photo', 'file' => UploadedFile::fake()->image('foto.jpg')];

        $this->actingAs($ctx['user'], 'sanctum')->post("/api/v1/pickups/{$ctx['pickup']->uuid}/attachments", $payload(), $this->header($ctx['op']))->assertStatus(201);
        $this->actingAs($ctx['user'], 'sanctum')->post("/api/v1/pickups/{$ctx['pickup']->uuid}/attachments", $payload(), $this->header($ctx['op']))->assertStatus(200);

        $this->assertSame(1, PickupAttachment::where('uuid', $uuid)->count(), 'no duplica el attachment');
    }

    #[Test]
    public function pickup_inexistente_en_el_operador_devuelve_404(): void
    {
        Storage::fake();
        $ctx = $this->context();

        $this->actingAs($ctx['user'], 'sanctum')->post(
            '/api/v1/pickups/'.Str::uuid().'/attachments',
            ['uuid' => (string) Str::uuid(), 'type' => 'bags_photo', 'file' => UploadedFile::fake()->image('foto.jpg')],
            $this->header($ctx['op']),
        )->assertStatus(404);
    }

    #[Test]
    public function requiere_permiso_pickup_complete(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'sin-permiso', []);

        $this->actingAs($user, 'sanctum')->post(
            '/api/v1/pickups/'.Str::uuid().'/attachments',
            ['uuid' => (string) Str::uuid(), 'type' => 'bags_photo', 'file' => UploadedFile::fake()->image('foto.jpg')],
            $this->header($op),
        )->assertForbidden();
    }
}
