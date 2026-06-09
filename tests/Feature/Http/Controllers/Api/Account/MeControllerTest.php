<?php

namespace Tests\Feature\Http\Controllers\Api\Account;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

class MeControllerTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithOperators;

    #[Test]
    public function usuario_autenticado_recibe_sus_datos_y_operadores(): void
    {
        $user = User::factory()->create(['name' => 'Gastón', 'email' => 'g@sana.local']);
        $this->addMembership($user, $this->createOperator('Operador A'), 'active');
        $this->addMembership($user, $this->createOperator('Operador B'), 'active');

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonPath('data.id', $user->id)
            // uuid: identificador externo del usuario, mismo que devuelve POST /login.
            // Cierra D4 (el front ya no preserva el uuid del login a mano en hydrate).
            ->assertJsonPath('data.uuid', $user->uuid)
            ->assertJsonPath('data.email', 'g@sana.local')
            ->assertJsonCount(2, 'data.operators')
            ->assertJsonStructure(['data' => ['id', 'uuid', 'name', 'email', 'operators' => [['id', 'uuid', 'name']]]]);
    }

    #[Test]
    public function los_operadores_se_devuelven_sin_header_de_operador_activo(): void
    {
        // Blinda el contrato: operators NO depende del team context (no se manda X-Operator-Id).
        $user = User::factory()->create();
        $this->addMembership($user, $this->createOperator(), 'active');

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.operators');
    }

    #[Test]
    public function solo_se_devuelven_operadores_con_membresia_activa(): void
    {
        $user = User::factory()->create();
        $this->addMembership($user, $this->createOperator('Activo'), 'active');
        $this->addMembership($user, $this->createOperator('Revocado'), 'revoked');

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/me')
            ->assertStatus(200)
            ->assertJsonCount(1, 'data.operators')
            ->assertJsonPath('data.operators.0.name', 'Activo');
    }

    #[Test]
    public function sin_autenticacion_devuelve_401(): void
    {
        $this->getJson('/api/v1/me')->assertStatus(401);
    }
}
