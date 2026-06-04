<?php

namespace Tests\Feature\Http\Controllers\Api\Account;

use App\Auth\Permissions;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * GET /api/v1/me/context (Ciclo 3 de B1) — roles y permisos EFECTIVOS del usuario
 * autenticado, scopeados al operador del header X-Operator-Id.
 *
 * Vive en el grupo auth:sanctum + resolve.operator (exige X-Operator-Id, valida
 * membresía activa y setea el team context de Spatie). Salida PLANA, sin wrapper
 * 'data': { "roles": [...], "permissions": [...] }. Super-admin global: roles =
 * ["super-admin"] y permissions = el catálogo completo (Permissions::all(), contrato).
 *
 * RED de TDD: la ruta /me/context todavía NO está registrada → el happy path debe
 * fallar por 404 (feature ausente), no por setup roto.
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 */
class MeContextControllerTest extends TestCase
{
    use RefreshDatabase;
    use InteractsWithOperators;

    /**
     * Crea un User con el rol GLOBAL 'super-admin' (clon inline del helper de
     * SuperAdminGateTest; NO se modifica ese test). El ROL es global
     * (roles.team_id = null); la ASIGNACIÓN exige team_id NOT NULL en el pivot, así
     * que se ancla a un operador cualquiera, irrelevante para isGlobalSuperAdmin().
     */
    private function makeSuperAdmin(): User
    {
        $registrar = app(PermissionRegistrar::class);
        $user = User::factory()->create();

        $prev = $registrar->getPermissionsTeamId();

        // Rol GLOBAL (roles.team_id = null): se crea con team context null.
        $registrar->setPermissionsTeamId(null);
        $role = Role::findOrCreate('super-admin');

        // Asignación: pivot team_id NOT NULL → anclar a un operador cualquiera.
        $anchor = $this->createOperator('Operador ancla');
        $registrar->setPermissionsTeamId($anchor->id);
        $user->assignRole($role);

        $registrar->setPermissionsTeamId($prev);

        return $user;
    }

    #[Test]
    public function usuario_comun_recibe_roles_y_permisos_de_su_operador(): void
    {
        $user = User::factory()->create();
        $op = $this->createOperator('Operador A');
        $this->addMembership($user, $op, 'active');
        $this->assignRoleInOperator($user, $op, 'admin', [Permissions::GENERATOR_VIEW]);

        $response = $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/context', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()
            ->assertJsonPath('roles', ['admin'])
            ->assertJsonMissingPath('data'); // salida PLANA, sin wrapper 'data'

        $this->assertContains(Permissions::GENERATOR_VIEW, $response->json('permissions'));
    }

    #[Test]
    public function super_admin_recibe_catalogo_completo(): void
    {
        $super = $this->makeSuperAdmin();
        $op = $this->createOperator('Operador SA');
        $this->addMembership($super, $op, 'active');

        $this->actingAs($super, 'sanctum')
            ->getJson('/api/v1/me/context', ['X-Operator-Id' => $op->uuid])
            ->assertOk()
            ->assertJsonPath('roles', ['super-admin'])
            ->assertJsonCount(count(\App\Auth\Permissions::all()), 'permissions'); // catálogo completo (contrato)
    }

    #[Test]
    public function sin_header_operator_devuelve_400(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/context')
            ->assertStatus(400);
    }

    #[Test]
    public function operador_sin_membresia_devuelve_403(): void
    {
        $user = User::factory()->create();
        $op = $this->createOperator('Sin membresia');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/me/context', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function sin_autenticacion_devuelve_401(): void
    {
        $op = $this->createOperator();

        $this->getJson('/api/v1/me/context', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(401);
    }
}
