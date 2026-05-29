<?php

namespace Tests\Feature\Auth;

use App\Auth\Permissions;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Autorización — Gate::before del super-admin GLOBAL (Ciclo 2a, decisión B).
 *
 * Rama de diseño: ROL GLOBAL. No hay flag is_super_admin en users (T01 cerrado),
 * así que el super-admin se identifica por el rol Spatie 'super-admin' con
 * team_id = null. El Gate::before lo concede TODO a ese usuario, de forma
 * INDEPENDIENTE del team context activo (cross-operador por naturaleza).
 *
 * CRÍTICO: el before NO debe abrir de más. Los tests negativos son el corazón
 * del ciclo: un no-super-admin no hereda nada, y can() sigue siendo la vía
 * normal de permisos (Spatie). El before devuelve null para no-super-admin (no
 * false), por lo que no corta el flujo de Spatie.
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 */
class SuperAdminGateTest extends TestCase
{
    use RefreshDatabase;

    private function registrar(): PermissionRegistrar
    {
        return app(PermissionRegistrar::class);
    }

    private function makeOperator(string $cuit): Operator
    {
        return Operator::create(['business_name' => 'Operador '.$cuit, 'cuit' => $cuit]);
    }

    /**
     * Crea un User con el rol GLOBAL 'super-admin'.
     *
     * El ROL es global (roles.team_id = null). La ASIGNACIÓN (model_has_roles)
     * exige team_id NOT NULL (parte de la PK en la migración Spatie), así que se
     * ancla a un team cualquiera; el Gate::before consulta el rol por nombre de
     * forma team-independiente, por lo que el ancla del pivot es irrelevante.
     */
    private function makeSuperAdmin(): User
    {
        $user = User::factory()->create();

        $prev = $this->registrar()->getPermissionsTeamId();

        // Rol GLOBAL (roles.team_id = null): se crea con team context null.
        $this->registrar()->setPermissionsTeamId(null);
        $role = Role::findOrCreate('super-admin');

        // Asignación: pivot team_id NOT NULL → anclar a un operador cualquiera.
        $anchor = $this->makeOperator('30-'.random_int(10000000, 99999999).'-0');
        $this->registrar()->setPermissionsTeamId($anchor->id);
        $user->assignRole($role);

        $this->registrar()->setPermissionsTeamId($prev);

        return $user;
    }

    // === POSITIVO: el before concede ===

    #[Test]
    public function super_admin_puede_cualquier_permiso(): void
    {
        $operator = $this->makeOperator('30-71280001-0');
        $super = $this->makeSuperAdmin();

        // Con un team context activo distinto (operador), el super-admin igual puede:
        // el before es independiente del team.
        $this->registrar()->setPermissionsTeamId($operator->id);

        $this->assertTrue($super->can(Permissions::GENERATOR_VIEW), 'super-admin puede generator.view');
        $this->assertTrue($super->can(Permissions::PLANT_DELETE), 'super-admin puede plant.delete');
        $this->assertTrue($super->can(Permissions::REPORT_VIEW_ALL), 'super-admin puede report.view_all');
        $this->assertTrue($super->can(Permissions::USER_SUSPEND), 'super-admin puede user.suspend');
    }

    #[Test]
    public function super_admin_es_cross_operador(): void
    {
        $opA = $this->makeOperator('30-71280010-0');
        $opB = $this->makeOperator('30-71280011-9');

        // Super-admin global: puede en A y en B.
        $super = $this->makeSuperAdmin();

        $this->registrar()->setPermissionsTeamId($opA->id);
        $this->assertTrue($super->can(Permissions::GENERATOR_VIEW), 'super-admin puede en operador A');
        $this->registrar()->setPermissionsTeamId($opB->id);
        $this->assertTrue($super->can(Permissions::GENERATOR_VIEW), 'super-admin puede en operador B (cross-operador)');

        // Contraste: un admin POR-TEAM de A NO puede en B.
        $adminA = User::factory()->create();
        $this->registrar()->setPermissionsTeamId($opA->id);
        Permission::findOrCreate(Permissions::GENERATOR_VIEW);
        $roleA = Role::findOrCreate('admin'); // rol del team A
        $roleA->givePermissionTo(Permissions::GENERATOR_VIEW);
        $adminA->assignRole($roleA);

        $this->assertTrue($adminA->can(Permissions::GENERATOR_VIEW), 'admin de A puede en A');

        // Instancia FRESCA al cambiar de team (la relación roles se cachea en el
        // modelo; en producción cada request trae un modelo nuevo).
        $this->registrar()->setPermissionsTeamId($opB->id);
        $adminAInB = User::find($adminA->id);
        $this->assertFalse($adminAInB->can(Permissions::GENERATOR_VIEW), 'admin de A NO puede en B (no es global)');
    }

    // === NEGATIVOS: el before NO abre de más ===

    #[Test]
    public function usuario_sin_rol_ni_flag_no_puede_nada(): void
    {
        $operator = $this->makeOperator('30-71280020-0');
        $user = User::factory()->create();

        $this->registrar()->setPermissionsTeamId($operator->id);

        $this->assertFalse($user->can(Permissions::GENERATOR_VIEW), 'user sin nada no puede generator.view');
        $this->assertFalse($user->can(Permissions::PLANT_DELETE), 'user sin nada no puede plant.delete');
        $this->assertFalse($user->can(Permissions::REPORT_VIEW_ALL), 'user sin nada no puede report.view_all');
    }

    #[Test]
    public function usuario_comun_no_hereda_permisos_del_super_admin(): void
    {
        $operator = $this->makeOperator('30-71280030-0');
        $user = User::factory()->create();

        $this->registrar()->setPermissionsTeamId($operator->id);

        // Le damos UN permiso concreto (vía rol del team).
        Permission::findOrCreate(Permissions::GENERATOR_VIEW);
        $role = Role::findOrCreate('viewer');
        $role->givePermissionTo(Permissions::GENERATOR_VIEW);
        $user->assignRole($role);

        // Tiene SOLO ese permiso; NO hereda los demás (no es super-admin).
        $this->assertTrue($user->can(Permissions::GENERATOR_VIEW), 'tiene el permiso asignado');
        $this->assertFalse($user->can(Permissions::GENERATOR_DELETE), 'NO hereda generator.delete (el before no lo matchea)');
        $this->assertFalse($user->can(Permissions::PLANT_DELETE), 'NO hereda plant.delete');
    }

    // === can() SIGUE SIENDO LA VÍA NORMAL ===

    #[Test]
    public function permiso_normal_via_can_sin_super_admin(): void
    {
        $operator = $this->makeOperator('30-71280040-0');
        $user = User::factory()->create();

        $this->registrar()->setPermissionsTeamId($operator->id);

        Permission::findOrCreate(Permissions::VEHICLE_CREATE);
        $role = Role::findOrCreate('fleet-manager');
        $role->givePermissionTo(Permissions::VEHICLE_CREATE);
        $user->assignRole($role);

        // El before devuelve null para este user (no super-admin) → Spatie resuelve
        // el permiso por-team normalmente.
        $this->assertTrue($user->can(Permissions::VEHICLE_CREATE), 'el permiso por-team funciona vía can() (flujo Spatie intacto)');
        $this->assertFalse($user->can(Permissions::VEHICLE_DELETE), 'lo que no tiene, no puede');
    }
}
