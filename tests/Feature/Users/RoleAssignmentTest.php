<?php

namespace Tests\Feature\Users;

use App\Auth\Permissions;
use App\Auth\Roles;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * PATCH /api/v1/users/{uuid}/role (ADR-0028) — el Administrativo asigna un rol OPERATIVO
 * a un usuario de su operador. Grupo auth:sanctum + resolve.operator + can:role.assign.
 * Reglas: lista blanca (sin Administrativo ni super-admin), un rol por operador (reemplaza),
 * anti-auto-modificación, scope al operador activo.
 *
 * RED de TDD: la ruta todavía NO está registrada → 404/403, no por setup roto.
 */
class RoleAssignmentTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    /** Crea los roles operativos como GLOBALES (team_id null), igual que RoleSeeder. */
    private function seedAssignableRoles(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $prev = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId(null);
        foreach (Roles::ASSIGNABLE_BY_ADMIN as $r) {
            Role::findOrCreate($r);
        }
        $registrar->setPermissionsTeamId($prev);
    }

    /** Administrativo con role.assign, miembro activo de $op. */
    private function makeAdmin(Operator $op): User
    {
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, Roles::ADMINISTRATIVO, [Permissions::ROLE_ASSIGN]);

        return $admin;
    }

    /** Miembro activo del operador, sin rol relevante. */
    private function member(Operator $op): User
    {
        $u = User::factory()->create();
        $this->addMembership($u, $op, 'active');

        return $u;
    }

    #[Test]
    public function asigna_un_rol_operativo_a_un_miembro(): void
    {
        $op = $this->createOperator('Operador A');
        $this->seedAssignableRoles();
        $admin = $this->makeAdmin($op);
        $target = $this->member($op);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$target->uuid}/role", ['role' => Roles::RECOLECTOR], ['X-Operator-Id' => $op->uuid])
            ->assertOk()
            ->assertJsonPath('data.uuid', $target->uuid)
            ->assertJsonPath('data.role', Roles::RECOLECTOR);

        app(PermissionRegistrar::class)->setPermissionsTeamId($op->id);
        $this->assertTrue($target->fresh()->hasRole(Roles::RECOLECTOR));
    }

    #[Test]
    public function reemplaza_el_rol_previo_en_el_operador(): void
    {
        $op = $this->createOperator('Operador A');
        $this->seedAssignableRoles();
        $admin = $this->makeAdmin($op);
        $target = $this->member($op);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$target->uuid}/role", ['role' => Roles::OPERADOR], ['X-Operator-Id' => $op->uuid])
            ->assertOk();
        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$target->uuid}/role", ['role' => Roles::GERENCIA], ['X-Operator-Id' => $op->uuid])
            ->assertOk();

        app(PermissionRegistrar::class)->setPermissionsTeamId($op->id);
        $roles = $target->fresh()->getRoleNames();
        $this->assertEquals([Roles::GERENCIA], $roles->all(), 'asignar reemplaza, no acumula');
    }

    #[Test]
    public function no_permite_asignar_el_rol_administrativo(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdmin($op);
        $target = $this->member($op);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$target->uuid}/role", ['role' => Roles::ADMINISTRATIVO], ['X-Operator-Id' => $op->uuid])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_not_assignable');
    }

    #[Test]
    public function no_permite_asignar_super_admin(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdmin($op);
        $target = $this->member($op);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$target->uuid}/role", ['role' => Roles::SUPER_ADMIN], ['X-Operator-Id' => $op->uuid])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_not_assignable');
    }

    #[Test]
    public function no_permite_modificar_su_propio_rol(): void
    {
        $op = $this->createOperator('Operador A');
        $this->seedAssignableRoles();
        $admin = $this->makeAdmin($op);

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$admin->uuid}/role", ['role' => Roles::OPERADOR], ['X-Operator-Id' => $op->uuid])
            ->assertStatus(422)
            ->assertJsonPath('code', 'cannot_modify_self');
    }

    #[Test]
    public function no_permite_asignar_a_un_usuario_de_otro_operador(): void
    {
        $opA = $this->createOperator('Operador A');
        $opB = $this->createOperator('Operador B');
        $this->seedAssignableRoles();
        $admin = $this->makeAdmin($opA);
        $foreign = $this->member($opB); // miembro de B, no de A

        $this->actingAs($admin, 'sanctum')
            ->patchJson("/api/v1/users/{$foreign->uuid}/role", ['role' => Roles::RECOLECTOR], ['X-Operator-Id' => $opA->uuid])
            ->assertStatus(403)
            ->assertJsonPath('code', 'operator_access_denied');
    }

    #[Test]
    public function requiere_el_permiso_role_assign(): void
    {
        $op = $this->createOperator('Operador A');
        $this->seedAssignableRoles();
        // Actor con un rol SIN role.assign (solo user.view).
        $actor = User::factory()->create();
        $this->addMembership($actor, $op, 'active');
        $this->assignRoleInOperator($actor, $op, 'solo-lectura', [Permissions::USER_VIEW]);
        $target = $this->member($op);

        $this->actingAs($actor, 'sanctum')
            ->patchJson("/api/v1/users/{$target->uuid}/role", ['role' => Roles::RECOLECTOR], ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function sin_autenticacion_devuelve_401(): void
    {
        $op = $this->createOperator();
        $target = $this->member($op);

        $this->patchJson("/api/v1/users/{$target->uuid}/role", ['role' => Roles::RECOLECTOR], ['X-Operator-Id' => $op->uuid])
            ->assertStatus(401);
    }
}
