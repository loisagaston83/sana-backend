<?php

namespace Tests\Feature\Users;

use App\Auth\Permissions;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * GET /api/v1/users (U-1a) — lista los miembros con membresia ACTIVA del operador
 * activo (X-Operator-Id). Vive en el grupo auth:sanctum + resolve.operator y exige
 * el permiso user.view via can: (Gate::authorize -> honra Gate::before, ADR-0020/0015).
 *
 * Cada item usa UserManagementResource liviano { uuid, name, email, status }, SIN
 * operators inline (no se reusa UserResource, que es de /me).
 *
 * RED de TDD: la ruta /users todavia NO esta registrada -> todo falla por 404
 * (feature ausente), no por setup roto. Driver = SQLite :memory: (phpunit.xml).
 */
class UsersIndexTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    /**
     * Crea un Administrativo con user.view, miembro activo de $op. Devuelve el User.
     */
    private function makeAdminWithUserView(Operator $op): User
    {
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, 'admin', [Permissions::USER_VIEW]);

        return $admin;
    }

    /**
     * Super-admin GLOBAL (clon del helper de MeContextControllerTest; NO se modifica
     * aquel). El rol es global (team_id=null); la asignacion se ancla a un operador
     * cualquiera (pivot team_id NOT NULL).
     */
    private function makeSuperAdmin(): User
    {
        $registrar = app(PermissionRegistrar::class);
        $user = User::factory()->create();

        $prev = $registrar->getPermissionsTeamId();

        $registrar->setPermissionsTeamId(null);
        $role = Role::findOrCreate('super-admin');

        $anchor = $this->createOperator('Operador ancla');
        $registrar->setPermissionsTeamId($anchor->id);
        $user->assignRole($role);

        $registrar->setPermissionsTeamId($prev);

        return $user;
    }

    #[Test]
    public function index_lista_miembros_activos_del_operador_activo(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithUserView($op);
        $u2 = User::factory()->create();
        $u3 = User::factory()->create();
        $this->addMembership($u2, $op, 'active');
        $this->addMembership($u3, $op, 'active');

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/users', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['uuid', 'name', 'email', 'status', 'role']]]);

        // El Resource es liviano: exactamente 5 claves (uuid/name/email/status/role),
        // sin 'operators' inline. El rol es el del operador activo (ADR-0028).
        $item = $response->json('data.0');
        $this->assertEqualsCanonicalizing(['uuid', 'name', 'email', 'status', 'role'], array_keys($item));

        $uuids = collect($response->json('data'))->pluck('uuid');
        $this->assertTrue($uuids->contains($admin->uuid));
        $this->assertTrue($uuids->contains($u2->uuid));
        $this->assertTrue($uuids->contains($u3->uuid));
    }

    #[Test]
    public function index_aisla_por_tenant(): void
    {
        $opA = $this->createOperator('Operador A');
        $opB = $this->createOperator('Operador B');
        $admin = $this->makeAdminWithUserView($opA);

        // X es miembro activo SOLO de B.
        $x = User::factory()->create();
        $this->addMembership($x, $opB, 'active');

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/users', ['X-Operator-Id' => $opA->uuid]);

        $response->assertOk();
        $uuids = collect($response->json('data'))->pluck('uuid');
        $this->assertFalse($uuids->contains($x->uuid), 'X (miembro de B) NO debe aparecer en el index de A');
    }

    #[Test]
    public function index_excluye_membresias_revoked(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithUserView($op);

        $y = User::factory()->create();
        $this->addMembership($y, $op, 'revoked');

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/users', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk();
        $uuids = collect($response->json('data'))->pluck('uuid');
        $this->assertFalse($uuids->contains($y->uuid), 'Y (membresia revoked) NO debe listarse');
    }

    #[Test]
    public function index_requiere_permiso_user_view(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        // Rol sin user.view (Recolector).
        $this->assignRoleInOperator($user, $op, 'Recolector', [Permissions::ROUTE_VIEW_OWN]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/users', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function index_super_admin_pasa_authz(): void
    {
        // can:user.view va por Gate::authorize -> Gate::before concede al super-admin
        // (ADR-0020/0015). Se siembra membresia activa SOLO en este test para superar
        // la capa de tenancy (resolve.operator); no contradice ADR-0019 en produccion.
        $super = $this->makeSuperAdmin();
        $op = $this->createOperator('Operador SA');
        $this->addMembership($super, $op, 'active');

        $this->actingAs($super, 'sanctum')
            ->getJson('/api/v1/users', ['X-Operator-Id' => $op->uuid])
            ->assertOk();
    }

    #[Test]
    public function index_sin_header_operator_devuelve_400(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/users')
            ->assertStatus(400);
    }

    #[Test]
    public function index_sin_membresia_activa_devuelve_403(): void
    {
        $user = User::factory()->create();
        $op = $this->createOperator('Sin membresia');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/users', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function index_sin_autenticacion_devuelve_401(): void
    {
        $op = $this->createOperator();

        $this->getJson('/api/v1/users', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(401);
    }
}
