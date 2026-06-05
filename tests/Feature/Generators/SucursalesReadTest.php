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
 * Lectura de Sucursales (GET /generators/{uuid}/sucursales, GET /sucursales/{uuid}).
 * Parte del agregado Generator; authZ por generator.view. Cubre listado anidado,
 * detalle, aislamiento multi-tenant y permisos. Prerequisito del front de rutas.
 */
class SucursalesReadTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private function adminWithGeneratorView(Operator $op): User
    {
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, 'admin', [Permissions::GENERATOR_VIEW]);

        return $admin;
    }

    private function generatorWithSucursales(Operator $op, int $count = 2): Generator
    {
        $generator = Generator::factory()->forOperator($op)->create();
        GeneratorSucursal::factory()->count($count)->create(['generator_id' => $generator->id]);

        return $generator;
    }

    private function header(Operator $op): array
    {
        return ['X-Operator-Id' => $op->uuid];
    }

    #[Test]
    public function index_lista_sucursales_del_generador(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->adminWithGeneratorView($op);
        $generator = $this->generatorWithSucursales($op, 3);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/generators/{$generator->uuid}/sucursales", $this->header($op));

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['uuid', 'alias', 'address_city', 'latitude', 'longitude', 'jurisdiction', 'active', 'responsibles_count']]]);
    }

    #[Test]
    public function index_404_si_el_generador_es_de_otro_operador(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->adminWithGeneratorView($op);
        $opB = $this->createOperator('Operador B');
        $genB = $this->generatorWithSucursales($opB);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/generators/{$genB->uuid}/sucursales", $this->header($op))
            ->assertStatus(404);
    }

    #[Test]
    public function show_devuelve_detalle_con_generator_uuid(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->adminWithGeneratorView($op);
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/sucursales/{$sucursal->uuid}", $this->header($op))
            ->assertOk()
            ->assertJsonPath('data.uuid', $sucursal->uuid)
            ->assertJsonPath('data.generator_uuid', $generator->uuid);
    }

    #[Test]
    public function show_404_si_la_sucursal_es_de_otro_operador(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->adminWithGeneratorView($op);
        $opB = $this->createOperator('Operador B');
        $genB = Generator::factory()->forOperator($opB)->create();
        $sucB = GeneratorSucursal::factory()->create(['generator_id' => $genB->id]);

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/v1/sucursales/{$sucB->uuid}", $this->header($op))
            ->assertStatus(404);
    }

    #[Test]
    public function index_requiere_permiso_generator_view(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'Recolector', [Permissions::ROUTE_VIEW_OWN]);
        $generator = Generator::factory()->forOperator($op)->create();

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/v1/generators/{$generator->uuid}/sucursales", $this->header($op))
            ->assertStatus(403);
    }

    #[Test]
    public function index_sin_autenticacion_devuelve_401(): void
    {
        $op = $this->createOperator('Operador A');
        $generator = Generator::factory()->forOperator($op)->create();

        $this->getJson("/api/v1/generators/{$generator->uuid}/sucursales", $this->header($op))
            ->assertStatus(401);
    }
}
