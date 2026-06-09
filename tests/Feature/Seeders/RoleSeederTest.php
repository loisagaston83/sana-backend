<?php

namespace Tests\Feature\Seeders;

use App\Auth\Permissions;
use App\Models\Operator;
use App\Models\User;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * RoleSeeder — 5 roles de negocio GLOBALES (roles.team_id = null) con la matriz
 * de permisos T02-A.
 *
 * Misma FORMA que el super-admin (rol global), pero SCOPE OPUESTO en runtime: el
 * super-admin cruza operadores (Gate::before team-independiente); los roles de
 * negocio NO cruzan — pasan por el flujo normal de Spatie y filtran por el
 * team_id de la ASIGNACIÓN.
 *
 * Driver de tests = SQLite :memory:. audit.console activo en TestCase.
 */
class RoleSeederTest extends TestCase
{
    use RefreshDatabase;

    /** Permisos esperados de Administrativo (prefijos user/generator/vehicle/driver/plant/route_template/pickup_request/pickup_correction + route.* explícitos, SANA-3/4 + role.assign, ADR-0028). */
    private const ADMINISTRATIVO_PERMISSIONS = [
        'user.view', 'user.create', 'user.update', 'user.suspend',
        'role.assign',
        'generator.view', 'generator.create', 'generator.update', 'generator.delete', 'generator.activate',
        'vehicle.view', 'vehicle.create', 'vehicle.update', 'vehicle.delete',
        'driver.view', 'driver.create', 'driver.update', 'driver.delete',
        'plant.view', 'plant.create', 'plant.update', 'plant.delete',
        'route.view', 'route.create', 'route.update', 'route.publish', 'route.close', 'route.delete',
        'route_template.view', 'route_template.create', 'route_template.update', 'route_template.delete',
        'pickup_request.view', 'pickup_request.create', 'pickup_request.update', 'pickup_request.delete', 'pickup_request.assign', 'pickup_request.cancel',
        'pickup_correction.create', 'pickup_correction.approve',
    ];

    private const BUSINESS_ROLES = ['Administrativo', 'Recolector', 'Operador', 'Gerencia', 'Generador'];

    private function registrar(): PermissionRegistrar
    {
        return app(PermissionRegistrar::class);
    }

    /** Siembra permisos (dependencia) + roles de negocio. */
    private function seedRoles(): void
    {
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
    }

    private function makeOperator(string $cuit): Operator
    {
        return Operator::create(['business_name' => 'Operador '.$cuit, 'cuit' => $cuit]);
    }

    #[Test]
    public function siembra_los_5_roles_globales(): void
    {
        $this->seedRoles();

        foreach (self::BUSINESS_ROLES as $name) {
            $this->assertDatabaseHas('roles', ['name' => $name, 'guard_name' => 'web', 'team_id' => null]);
        }

        $count = Role::whereIn('name', self::BUSINESS_ROLES)->whereNull('team_id')->count();
        $this->assertSame(5, $count, 'deben existir los 5 roles de negocio globales (team_id null)');
    }

    #[Test]
    public function cada_rol_tiene_sus_permisos_de_la_matriz(): void
    {
        $this->seedRoles();
        $this->registrar()->setPermissionsTeamId(null);

        $expected = [
            'Administrativo' => self::ADMINISTRATIVO_PERMISSIONS,
            'Recolector' => [Permissions::ROUTE_VIEW_OWN, Permissions::PICKUP_CREATE, Permissions::PICKUP_COMPLETE],
            'Operador' => [Permissions::RECEPTION_CREATE, Permissions::RECEPTION_RECONCILE],
            'Gerencia' => [Permissions::DASHBOARD_VIEW, Permissions::REPORT_VIEW_ALL],
            'Generador' => [Permissions::TROQUEL_VIEW, Permissions::REPORT_VIEW],
        ];

        foreach ($expected as $roleName => $permissions) {
            $role = Role::where('name', $roleName)->whereNull('team_id')->first();
            $this->assertNotNull($role, "el rol {$roleName} debe existir");

            $actual = $role->permissions->pluck('name')->sort()->values()->all();
            sort($permissions);

            $this->assertSame(
                $permissions,
                $actual,
                "el rol {$roleName} debe tener EXACTAMENTE los permisos de la matriz T02-A (no más, no menos)"
            );
        }
    }

    #[Test]
    public function es_idempotente(): void
    {
        $this->seedRoles();
        $this->seed(RoleSeeder::class); // segunda corrida

        $this->assertSame(5, Role::whereIn('name', self::BUSINESS_ROLES)->whereNull('team_id')->count(), 'los roles no se duplican');

        $admin = Role::where('name', 'Administrativo')->whereNull('team_id')->first();
        $this->assertCount(
            count(self::ADMINISTRATIVO_PERMISSIONS),
            $admin->permissions,
            'los permisos de Administrativo no se duplican'
        );
    }

    #[Test]
    public function rol_de_negocio_global_no_cruza_tenants(): void
    {
        $this->seedRoles();

        $opA = $this->makeOperator('30-71290001-0');
        $opB = $this->makeOperator('30-71290002-9');

        $user = User::factory()->create();

        // Asignar Administrativo EN Operador A (pivot model_has_roles.team_id = A).
        $this->registrar()->setPermissionsTeamId($opA->id);
        $user->assignRole('Administrativo');

        // En A: puede (el rol aplica en su team de asignación).
        $this->assertTrue($user->can(Permissions::GENERATOR_VIEW), 'el rol de negocio aplica en el team donde se asignó (A)');

        // En B: instancia FRESCA (la relación roles se cachea; lección de Ciclo 2a).
        $this->registrar()->setPermissionsTeamId($opB->id);
        $userInB = User::find($user->id);
        $this->assertFalse($userInB->can(Permissions::GENERATOR_VIEW), 'el rol de negocio NO cruza a otro tenant (B)');
    }

    #[Test]
    public function contraste_super_admin_si_cruza(): void
    {
        $this->seedRoles(); // PermissionSeeder crea el rol super-admin global

        $opA = $this->makeOperator('30-71290010-0');
        $opB = $this->makeOperator('30-71290011-9');

        $super = User::factory()->create();

        // Asignar super-admin EN A (mismo patrón de asignación anclada).
        $this->registrar()->setPermissionsTeamId($opA->id);
        $super->assignRole('super-admin');

        // A diferencia del rol de negocio, el super-admin SÍ cruza a B (Gate::before
        // team-independiente). Misma forma global, scope opuesto.
        $this->registrar()->setPermissionsTeamId($opB->id);
        $superInB = User::find($super->id);
        $this->assertTrue($superInB->can(Permissions::GENERATOR_VIEW), 'el super-admin SÍ cruza tenants (contraste con el rol de negocio)');
    }

    #[Test]
    public function no_genera_audits(): void
    {
        $this->seedRoles();

        // Role/Permission no son auditables; withoutAuditing del seeder mantiene
        // audits en 0 (guard de consistencia con el resto del set de seeders).
        $this->assertDatabaseCount('audits', 0);
    }
}
