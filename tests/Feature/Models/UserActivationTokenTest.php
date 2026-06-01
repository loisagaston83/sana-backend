<?php

namespace Tests\Feature\Models;

use App\Models\User;
use App\Models\UserActivationToken;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Modelo UserActivationToken + factory (states) + relación User->activationTokens()
 * (T04-A0). Cardinalidad 1:N (data-model NC-7: token single-use, renovable; un user
 * acumula tokens históricos). FK user_id en la tabla hija → HasMany.
 *
 * Convención de relaciones del repo (ver UserOperatorRelationTest): sanity assert de
 * conteo antes de tocar la relación + blindaje con un SEGUNDO actor para que el RED
 * sea "relación/clase inexistente" y no "setup roto" ni un falso oráculo.
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 */
class UserActivationTokenTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function activation_tokens_es_una_relacion_has_many(): void
    {
        $user = User::factory()->create();

        $this->assertInstanceOf(HasMany::class, $user->activationTokens());
    }

    #[Test]
    public function activation_tokens_devuelve_solo_los_del_user(): void
    {
        $user = User::factory()->create();
        UserActivationToken::factory()->count(2)->create(['user_id' => $user->id]);

        // Segundo actor: su token NO debe aparecer en la relación del primero.
        $otro = User::factory()->create();
        $tokenAjeno = UserActivationToken::factory()->create(['user_id' => $otro->id]);

        // Sanity: el setup se armó (RED debe ser "relación inexistente", no "setup roto").
        $this->assertDatabaseCount('user_activation_tokens', 3);

        $tokens = $user->activationTokens()->get();

        $this->assertCount(2, $tokens, 'activationTokens() debe devolver solo los tokens del user');
        $this->assertTrue(
            $tokens->every(fn ($t) => $t->user_id === $user->id),
            'todos los tokens devueltos deben pertenecer al user'
        );
        $this->assertFalse(
            $tokens->contains('id', $tokenAjeno->id),
            'NO debe incluir el token de otro user'
        );
    }

    #[Test]
    public function factory_base_produce_token_valido(): void
    {
        $token = UserActivationToken::factory()->create();

        $this->assertTrue($token->expires_at->isFuture(), 'el token base debe expirar en el futuro');
        $this->assertNull($token->used_at, 'el token base no debe estar usado');
    }

    #[Test]
    public function factory_state_expired_pone_expires_at_en_el_pasado(): void
    {
        $token = UserActivationToken::factory()->expired()->create();

        $this->assertTrue($token->expires_at->isPast(), 'expired() debe poner expires_at en el pasado');
    }

    #[Test]
    public function factory_state_used_pone_used_at_no_null(): void
    {
        $token = UserActivationToken::factory()->used()->create();

        $this->assertNotNull($token->used_at, 'used() debe setear used_at');
    }
}
