<?php

namespace Tests\Feature\Seeders;

use App\Auth\Permissions;
use App\Models\Operator;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\SuperAdminSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use ReflectionClass;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Seeders del set de auth (Ciclo 2b): permisos del catálogo + rol super-admin
 * GLOBAL + usuario super-admin. Idempotentes, envueltos en withoutAuditing,
 * password por env con FAIL-FAST (nunca hardcodeada).
 *
 * Driver de tests = SQLite :memory:. audit.console activo en TestCase (por eso
 * no_genera_audits es significativo: sin withoutAuditing, el seed crearía audits).
 */
class AuthSeederTest extends TestCase
{
    use RefreshDatabase;

    private const SUPERADMIN_EMAIL = 'superadmin@sana.local';

    protected function setUp(): void
    {
        parent::setUp();

        // DatabaseSeeder ahora incluye UserSeeder, que hace fail-fast sin
        // SANA_DEMO_PASSWORD. Estos tests siembran el set completo, así que la
        // env demo debe estar presente; acá no se asertan los usuarios demo
        // (eso es responsabilidad de UserSeederTest).
        $this->setDemoPassword('demo-secret-test');
    }

    protected function tearDown(): void
    {
        $this->setSuperAdminPassword(null);
        $this->setDemoPassword(null);
        parent::tearDown();
    }

    /** Setea/limpia SANA_SUPERADMIN_PASSWORD en las tres fuentes que lee env(). */
    private function setSuperAdminPassword(?string $value): void
    {
        if ($value === null) {
            unset($_ENV['SANA_SUPERADMIN_PASSWORD'], $_SERVER['SANA_SUPERADMIN_PASSWORD']);
            putenv('SANA_SUPERADMIN_PASSWORD');

            return;
        }

        $_ENV['SANA_SUPERADMIN_PASSWORD'] = $value;
        $_SERVER['SANA_SUPERADMIN_PASSWORD'] = $value;
        putenv('SANA_SUPERADMIN_PASSWORD='.$value);
    }

    /** Setea/limpia SANA_DEMO_PASSWORD (UserSeeder, vía DatabaseSeeder) en las tres fuentes que lee env(). */
    private function setDemoPassword(?string $value): void
    {
        if ($value === null) {
            unset($_ENV['SANA_DEMO_PASSWORD'], $_SERVER['SANA_DEMO_PASSWORD']);
            putenv('SANA_DEMO_PASSWORD');

            return;
        }

        $_ENV['SANA_DEMO_PASSWORD'] = $value;
        $_SERVER['SANA_DEMO_PASSWORD'] = $value;
        putenv('SANA_DEMO_PASSWORD='.$value);
    }

    private function catalogPermissions(): array
    {
        return array_values((new ReflectionClass(Permissions::class))->getConstants());
    }

    #[Test]
    public function siembra_todos_los_permisos_del_catalogo(): void
    {
        $this->setSuperAdminPassword('secret-test-pass');
        $this->seed(DatabaseSeeder::class);

        $catalog = $this->catalogPermissions();
        foreach ($catalog as $permission) {
            $this->assertDatabaseHas('permissions', ['name' => $permission, 'guard_name' => 'web']);
        }

        $this->assertSame(count($catalog), Permission::count(), 'la cantidad de permisos sembrados debe == catálogo');
    }

    #[Test]
    public function siembra_rol_super_admin_global(): void
    {
        $this->setSuperAdminPassword('secret-test-pass');
        $this->seed(DatabaseSeeder::class);

        // Rol global: team_id NULL (como lo consume el Gate::before del Ciclo 2a).
        $this->assertDatabaseHas('roles', ['name' => 'super-admin', 'guard_name' => 'web', 'team_id' => null]);
    }

    #[Test]
    public function siembra_usuario_super_admin_con_rol(): void
    {
        $this->setSuperAdminPassword('secret-test-pass');
        $this->seed(DatabaseSeeder::class);

        $this->assertDatabaseHas('users', ['email' => self::SUPERADMIN_EMAIL]);

        $user = User::where('email', self::SUPERADMIN_EMAIL)->first();

        // Consulta team-independiente del rol (igual que el Gate::before).
        $registrar = app(PermissionRegistrar::class);
        $teams = $registrar->teams;
        $registrar->teams = false;
        $hasSuperAdmin = $user->roles()->where('name', 'super-admin')->exists();
        $registrar->teams = $teams;

        $this->assertTrue($hasSuperAdmin, 'el usuario super-admin debe tener el rol global super-admin');

        // Integración con Ciclo 2a: el Gate::before le concede cualquier permiso.
        $this->assertTrue($user->can(Permissions::GENERATOR_VIEW), 'super-admin puede vía Gate::before');
    }

    #[Test]
    public function es_idempotente(): void
    {
        $this->setSuperAdminPassword('secret-test-pass');

        $this->seed(DatabaseSeeder::class);
        $this->seed(DatabaseSeeder::class); // segunda corrida

        $this->assertSame(count($this->catalogPermissions()), Permission::count(), 'permisos no se duplican');
        $this->assertSame(1, Role::where('name', 'super-admin')->count(), 'el rol super-admin no se duplica');
        $this->assertSame(1, User::where('email', self::SUPERADMIN_EMAIL)->count(), 'el usuario super-admin no se duplica');
        $this->assertSame(2, Operator::count(), 'los operadores no se duplican');
    }

    #[Test]
    public function fail_fast_sin_password(): void
    {
        // SIN SANA_SUPERADMIN_PASSWORD: el seeder DEBE lanzar y NO crear el usuario.
        $this->setSuperAdminPassword(null);

        $caught = false;
        try {
            $this->seed(SuperAdminSeeder::class);
        } catch (\RuntimeException $e) {
            $caught = true;
            $this->assertStringContainsString(
                'SANA_SUPERADMIN_PASSWORD',
                $e->getMessage(),
                'el mensaje de la excepción debe nombrar la env faltante (causa correcta)'
            );
        }

        $this->assertTrue($caught, 'sin SANA_SUPERADMIN_PASSWORD el seeder debe lanzar excepción (fail-fast)');
        $this->assertDatabaseMissing('users', ['email' => self::SUPERADMIN_EMAIL]);
    }

    #[Test]
    public function no_genera_audits(): void
    {
        $this->setSuperAdminPassword('secret-test-pass');
        $this->seed(DatabaseSeeder::class);

        // withoutAuditing efectivo: el seed no deja rastro en audits (aunque
        // audit.console esté activo en TestCase).
        $this->assertDatabaseCount('audits', 0);
    }
}
