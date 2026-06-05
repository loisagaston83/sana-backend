<?php

namespace Tests\Feature\Generators;

use App\Auth\Permissions;
use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Escritura de Sucursales (POST /generators/{uuid}/sucursales, PATCH/DELETE
 * /sucursales/{uuid}). Parte del agregado Generator; authZ por generator.update
 * (alta/edición) y generator.delete (baja). Cubre CRUD, aislamiento y permisos.
 */
class SucursalesWriteTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private const PERMS = [
        Permissions::GENERATOR_VIEW,
        Permissions::GENERATOR_UPDATE,
        Permissions::GENERATOR_DELETE,
    ];

    private function admin(Operator $op, array $perms = self::PERMS): User
    {
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, 'admin', $perms);

        return $admin;
    }

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid];
    }

    private function payload(): array
    {
        return [
            'alias' => 'Sede Nueva',
            'address_street' => 'Av. Test',
            'address_number' => '742',
            'address_city' => 'La Plata',
            'address_province' => 'Buenos Aires',
            'address_postal_code' => '1900',
            'latitude' => -34.92,
            'longitude' => -57.95,
            'jurisdiction' => 'baires_provincia',
        ];
    }

    #[Test]
    public function store_crea_sucursal_bajo_el_generador(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->admin($op);
        $generator = Generator::factory()->forOperator($op)->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/generators/{$generator->uuid}/sucursales", $this->payload(), $this->header($op))
            ->assertCreated()
            ->assertJsonPath('data.alias', 'Sede Nueva')
            ->assertJsonPath('data.generator_uuid', $generator->uuid);

        $this->assertDatabaseHas('generator_sucursales', [
            'generator_id' => $generator->id,
            'operator_id' => $op->id,
            'alias' => 'Sede Nueva',
        ]);
    }

    #[Test]
    public function store_404_si_el_generador_es_de_otro_operador(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->admin($op);
        $opB = $this->createOperator('Operador B');
        $genB = Generator::factory()->forOperator($opB)->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/generators/{$genB->uuid}/sucursales", $this->payload(), $this->header($op))
            ->assertStatus(404);
    }

    #[Test]
    public function store_requiere_permiso_generator_update(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->admin($op, [Permissions::GENERATOR_VIEW]); // sin update
        $generator = Generator::factory()->forOperator($op)->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/v1/generators/{$generator->uuid}/sucursales", $this->payload(), $this->header($op))
            ->assertStatus(403);
    }

    #[Test]
    public function store_valida_jurisdiccion(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->admin($op);
        $generator = Generator::factory()->forOperator($op)->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson(
                "/api/v1/generators/{$generator->uuid}/sucursales",
                [...$this->payload(), 'jurisdiction' => 'marte'],
                $this->header($op),
            )
            ->assertStatus(422);
    }

    #[Test]
    public function update_edita_sucursal(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->admin($op);
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/sucursales/{$sucursal->uuid}", ['alias' => 'Renombrada'], $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.alias', 'Renombrada');
    }

    #[Test]
    public function update_404_si_es_de_otro_operador(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->admin($op);
        $opB = $this->createOperator('Operador B');
        $genB = Generator::factory()->forOperator($opB)->create();
        $sucB = GeneratorSucursal::factory()->create(['generator_id' => $genB->id]);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/sucursales/{$sucB->uuid}", ['alias' => 'X'], $this->header($op))
            ->assertStatus(404);
    }

    #[Test]
    public function destroy_baja_sucursal(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->admin($op);
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/sucursales/{$sucursal->uuid}", [], $this->header($op))
            ->assertOk();

        $this->assertSoftDeleted('generator_sucursales', ['id' => $sucursal->id]);
    }

    #[Test]
    public function destroy_requiere_permiso_generator_delete(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->admin($op, [Permissions::GENERATOR_VIEW, Permissions::GENERATOR_UPDATE]); // sin delete
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);

        $this->actingAs($admin, 'sanctum')
            ->deleteJson("/api/v1/sucursales/{$sucursal->uuid}", [], $this->header($op))
            ->assertStatus(403);
    }
}
