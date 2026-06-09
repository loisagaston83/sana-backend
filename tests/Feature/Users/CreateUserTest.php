<?php

namespace Tests\Feature\Users;

use App\Auth\Permissions;
use App\Auth\Roles;
use App\Models\Operator;
use App\Models\User;
use App\Notifications\ActivationNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * POST /api/v1/users (F2 / ADR-0028) — el Administrativo da de alta un usuario en SU
 * operador con un rol operativo. El usuario nace `pending_activation`, se le crea
 * membresía activa en el operador, se le asigna el rol (lista blanca) y se le envía el
 * email de activación (reusa ActivationService). Grupo auth:sanctum + resolve.operator +
 * can:user.create. RED: la ruta POST /users todavía no existe.
 */
class CreateUserTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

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

    private function makeAdmin(Operator $op): User
    {
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, Roles::ADMINISTRATIVO, [Permissions::USER_CREATE]);

        return $admin;
    }

    #[Test]
    public function crea_un_usuario_pendiente_con_rol_y_envia_activacion(): void
    {
        Notification::fake();
        $op = $this->createOperator('Operador A');
        $this->seedAssignableRoles();
        $admin = $this->makeAdmin($op);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'Nueva Persona',
                'email' => 'nueva@sana.test',
                'role' => Roles::RECOLECTOR,
            ], ['X-Operator-Id' => $op->uuid])
            ->assertStatus(201)
            ->assertJsonPath('data.email', 'nueva@sana.test')
            ->assertJsonPath('data.status', 'pending_activation')
            ->assertJsonPath('data.role', Roles::RECOLECTOR);

        $created = User::where('email', 'nueva@sana.test')->firstOrFail();
        $this->assertSame('pending_activation', $created->status);

        // Membresía activa en el operador.
        $this->assertTrue($op->users()->where('users.id', $created->id)->exists());

        // Rol asignado en el team del operador.
        app(PermissionRegistrar::class)->setPermissionsTeamId($op->id);
        $this->assertTrue($created->fresh()->hasRole(Roles::RECOLECTOR));

        // Email de activación enviado.
        Notification::assertSentTo($created, ActivationNotification::class);
    }

    #[Test]
    public function no_crea_usuario_con_un_rol_no_asignable(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdmin($op);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'Otro Admin',
                'email' => 'otroadmin@sana.test',
                'role' => Roles::ADMINISTRATIVO,
            ], ['X-Operator-Id' => $op->uuid])
            ->assertStatus(422)
            ->assertJsonPath('code', 'role_not_assignable');

        $this->assertFalse(User::where('email', 'otroadmin@sana.test')->exists());
    }

    #[Test]
    public function rechaza_email_duplicado(): void
    {
        $op = $this->createOperator('Operador A');
        $this->seedAssignableRoles();
        $admin = $this->makeAdmin($op);
        User::factory()->create(['email' => 'existe@sana.test']);

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'Repetida',
                'email' => 'existe@sana.test',
                'role' => Roles::RECOLECTOR,
            ], ['X-Operator-Id' => $op->uuid])
            ->assertStatus(422);
    }

    #[Test]
    public function requiere_el_permiso_user_create(): void
    {
        $op = $this->createOperator('Operador A');
        $this->seedAssignableRoles();
        $actor = User::factory()->create();
        $this->addMembership($actor, $op, 'active');
        $this->assignRoleInOperator($actor, $op, 'solo-lectura', [Permissions::USER_VIEW]);

        $this->actingAs($actor, 'sanctum')
            ->postJson('/api/v1/users', [
                'name' => 'X',
                'email' => 'x@sana.test',
                'role' => Roles::RECOLECTOR,
            ], ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function sin_autenticacion_devuelve_401(): void
    {
        $op = $this->createOperator();

        $this->postJson('/api/v1/users', [
            'name' => 'X',
            'email' => 'x@sana.test',
            'role' => Roles::RECOLECTOR,
        ], ['X-Operator-Id' => $op->uuid])
            ->assertStatus(401);
    }
}
