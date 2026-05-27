<?php

namespace Tests\Feature\Routes;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ApiRouteGroupsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $router = $this->app['router'];

        $router->get('/api/v1/probe-auth', fn () => response()->json(['ok' => true]))
            ->middleware('auth:sanctum');

        $router->get('/api/v1/probe-operator', fn () => response()->json(['ok' => true]))
            ->middleware(['auth:sanctum', 'resolve.operator']);
    }

    #[Test]
    public function public_health_route_responds_without_auth(): void
    {
        $this->getJson('/api/v1/health')
            ->assertStatus(200)
            ->assertJsonFragment(['status' => 'ok']);
    }

    #[Test]
    public function sanctum_group_requires_authentication(): void
    {
        $this->getJson('/api/v1/probe-auth')
            ->assertStatus(401);
    }

    #[Test]
    public function operator_group_requires_authentication(): void
    {
        $this->getJson('/api/v1/probe-operator')
            ->assertStatus(401);
    }

    #[Test]
    public function operator_group_requires_operator_header(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/probe-operator')
            ->assertStatus(400)
            ->assertJsonFragment(['code' => 'operator_header_missing']);
    }
}
