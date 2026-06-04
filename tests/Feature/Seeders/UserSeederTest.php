<?php

namespace Tests\Feature\Seeders;

use App\Auth\Permissions;
use App\Models\Operator;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\UserSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * UserSeeder — usuarios de demo multi-perfil (uno por rol de negocio), cada uno
 * con: usuario activo + membresía ACTIVA en operator_user + rol de negocio
 * GLOBAL anclado al operador (model_has_roles.team_id = operador). Idempotente,
 * envuelto en withoutAuditing, password por env SANA_DEMO_PASSWORD con FAIL-FAST
 * (nunca hardcodeada) — misma política que SuperAdminSeeder.
 *
 * 6 usuarios: 5 en Operador A (uno por rol) + 1 Administrativo en Operador B,
 * este último para demostrar el aislamiento multi-tenant (no cruza a A).
 *
 * Corre vía DatabaseSeeder (queda cableado DESPUÉS de SuperAdminSeeder: depende
 * de roles + operadores ya sembrados). Driver de tests = SQLite :memory:.
 * audit.console activo en TestCase (no_genera_audits es significativo).
 */
class UserSeederTest extends TestCase
{
    use RefreshDatabase;

    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const OPERATOR_B_CUIT = '30-71234568-2';

    protected function tearDown(): void
    {
        $this->setEnvVar('SANA_DEMO_PASSWORD', null);
        $this->setEnvVar('SANA_SUPERADMIN_PASSWORD', null);
        parent::tearDown();
    }

    /** Setea/limpia una env en las tres fuentes que lee env() (igual que AuthSeederTest). */
    private function setEnvVar(string $key, ?string $value): void
    {
        if ($value === null) {
            unset($_ENV[$key], $_SERVER[$key]);
            putenv($key);

            return;
        }

        $_ENV[$key] = $value;
        $_SERVER[$key] = $value;
        putenv($key.'='.$value);
    }

    /**
     * Matriz esperada de usuarios demo: email => rol de negocio + operador de
     * anclaje (por CUIT) + un permiso muestra que ese rol concede (para verificar
     * que el rol quedó efectivamente anclado al team del operador).
     *
     * @return array<string, array{role: string, cuit: string, can: string}>
     */
    private function expectedDemoUsers(): array
    {
        return [
            'administrativo@sana.local' => ['role' => 'Administrativo', 'cuit' => self::OPERATOR_A_CUIT, 'can' => Permissions::GENERATOR_VIEW],
            'recolector@sana.local' => ['role' => 'Recolector', 'cuit' => self::OPERATOR_A_CUIT, 'can' => Permissions::PICKUP_CREATE],
            'operador@sana.local' => ['role' => 'Operador', 'cuit' => self::OPERATOR_A_CUIT, 'can' => Permissions::RECEPTION_CREATE],
            'gerencia@sana.local' => ['role' => 'Gerencia', 'cuit' => self::OPERATOR_A_CUIT, 'can' => Permissions::DASHBOARD_VIEW],
            'generador@sana.local' => ['role' => 'Generador', 'cuit' => self::OPERATOR_A_CUIT, 'can' => Permissions::TROQUEL_VIEW],
            'administrativo.b@sana.local' => ['role' => 'Administrativo', 'cuit' => self::OPERATOR_B_CUIT, 'can' => Permissions::GENERATOR_VIEW],
        ];
    }

    /** Siembra todo el set (DatabaseSeeder), con ambas passwords presentes. */
    private function seedAll(): void
    {
        $this->setEnvVar('SANA_SUPERADMIN_PASSWORD', 'super-secret-test');
        $this->setEnvVar('SANA_DEMO_PASSWORD', 'demo-secret-test');
        $this->seed(DatabaseSeeder::class);
    }

    private function operatorByCuit(string $cuit): Operator
    {
        return Operator::where('cuit', $cuit)->firstOrFail();
    }

    /**
     * ¿El usuario puede $permission DENTRO del team del operador? Instancia FRESCA
     * por la cache de la relación roles (lección de Ciclo 2a / RoleSeederTest).
     */
    private function userCanInOperator(string $email, int $operatorId, string $permission): bool
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($operatorId);

        $user = User::where('email', $email)->first();
        $can = $user->can($permission);

        $registrar->setPermissionsTeamId($previous);

        return $can;
    }

    #[Test]
    public function siembra_los_6_usuarios_demo_activos(): void
    {
        $this->seedAll();

        foreach ($this->expectedDemoUsers() as $email => $_) {
            $this->assertDatabaseHas('users', ['email' => $email, 'status' => 'active']);

            $user = User::where('email', $email)->first();
            $this->assertNotNull($user, "el usuario demo {$email} debe existir");
            $this->assertNotNull($user->activated_at, "el usuario demo {$email} debe estar activado");
        }

        $this->assertSame(
            6,
            User::whereIn('email', array_keys($this->expectedDemoUsers()))->count(),
            'deben existir exactamente los 6 usuarios demo'
        );
    }

    #[Test]
    public function cada_usuario_demo_tiene_membership_activa_en_su_operador(): void
    {
        $this->seedAll();

        foreach ($this->expectedDemoUsers() as $email => $spec) {
            $user = User::where('email', $email)->first();
            $operator = $this->operatorByCuit($spec['cuit']);

            $this->assertDatabaseHas('operator_user', [
                'user_id' => $user->id,
                'operator_id' => $operator->id,
                'status' => 'active',
            ]);
        }
    }

    #[Test]
    public function cada_usuario_demo_tiene_su_rol_anclado_al_operador(): void
    {
        $this->seedAll();

        foreach ($this->expectedDemoUsers() as $email => $spec) {
            $operator = $this->operatorByCuit($spec['cuit']);

            $this->assertTrue(
                $this->userCanInOperator($email, $operator->id, $spec['can']),
                "el usuario {$email} debe poder '{$spec['can']}' en su operador (rol {$spec['role']} anclado)"
            );
        }
    }

    #[Test]
    public function administrativo_de_b_no_cruza_al_operador_a(): void
    {
        $this->seedAll();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $opB = $this->operatorByCuit(self::OPERATOR_B_CUIT);
        $email = 'administrativo.b@sana.local';

        $this->assertTrue(
            $this->userCanInOperator($email, $opB->id, Permissions::GENERATOR_VIEW),
            'el Administrativo de B puede en su propio operador (B)'
        );

        $this->assertFalse(
            $this->userCanInOperator($email, $opA->id, Permissions::GENERATOR_VIEW),
            'el Administrativo de B NO cruza al operador A (aislamiento multi-tenant)'
        );
    }

    #[Test]
    public function es_idempotente(): void
    {
        $this->seedAll();
        $this->seed(DatabaseSeeder::class); // segunda corrida

        $emails = array_keys($this->expectedDemoUsers());
        $this->assertSame(6, User::whereIn('email', $emails)->count(), 'los usuarios demo no se duplican');

        foreach ($this->expectedDemoUsers() as $email => $_) {
            $user = User::where('email', $email)->first();
            $this->assertSame(
                1,
                DB::table('operator_user')->where('user_id', $user->id)->count(),
                "la membresía de {$email} no se duplica"
            );
        }
    }

    #[Test]
    public function fail_fast_sin_demo_password(): void
    {
        // SIN SANA_DEMO_PASSWORD: el seeder DEBE lanzar y NO crear usuarios demo.
        $this->setEnvVar('SANA_DEMO_PASSWORD', null);

        $caught = false;
        try {
            $this->seed(UserSeeder::class);
        } catch (RuntimeException $e) {
            $caught = true;
            $this->assertStringContainsString(
                'SANA_DEMO_PASSWORD',
                $e->getMessage(),
                'el mensaje de la excepción debe nombrar la env faltante (causa correcta)'
            );
        }

        $this->assertTrue($caught, 'sin SANA_DEMO_PASSWORD el seeder debe lanzar excepción (fail-fast)');
        $this->assertDatabaseMissing('users', ['email' => 'administrativo@sana.local']);
    }

    #[Test]
    public function no_genera_audits(): void
    {
        $this->seedAll();

        // withoutAuditing efectivo: el seed no deja rastro en audits.
        $this->assertDatabaseCount('audits', 0);
    }
}
