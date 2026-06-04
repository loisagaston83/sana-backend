<?php

namespace Tests\Feature\Seeders;

use App\Auth\Permissions;
use App\Models\Driver;
use App\Models\Operator;
use App\Models\User;
use Database\Seeders\DriverSeeder;
use Database\Seeders\OperatorSeeder;
use Database\Seeders\PermissionSeeder;
use Database\Seeders\RoleSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * DriverSeeder — choferes de DEMO de la flota (vertical Drivers U-1a), para ver el
 * index con datos reales y validar el aislamiento multi-tenant en vivo.
 *
 * 11 choferes: 8 en Operador A + 3 en Operador B. Los de B prueban que el index de
 * A NO los muestra (aislamiento por operator_id directo + global scope de
 * BelongsToOperator).
 *
 * Cada chofer necesita un user PROPIO (FK NOT NULL + unique (operator_id, user_id),
 * modelo B / ADR-0014): el seeder crea 11 users demo dedicados con membresia ACTIVA
 * + rol Recolector anclado al operador, y recien despues los drivers. Password desde
 * SANA_DEMO_PASSWORD con fail-fast (misma politica que UserSeeder).
 *
 * Los 8 de A cubren los 3 estados reales del enum (active/on_leave/inactive).
 * Idempotente (firstOrCreate por (operator_id, user_id)) y envuelto en
 * withoutAuditing. Depende de PermissionSeeder + RoleSeeder + OperatorSeeder ya
 * ejecutados: corre DESPUES en DatabaseSeeder. Driver de tests = SQLite :memory:.
 *
 * RED de TDD: la clase DriverSeeder todavia NO existe -> el seed falla al resolverla
 * (seeder inexistente), NO por falta de deps (Permission/Role/Operator se corren
 * primero, dejando todo sembrado).
 */
class DriverSeederTest extends TestCase
{
    use RefreshDatabase;

    private const OPERATOR_A_CUIT = '30-71234567-4';

    private const OPERATOR_B_CUIT = '30-71234568-2';

    private const EXPECTED_A = 8;

    private const EXPECTED_B = 3;

    protected function tearDown(): void
    {
        $this->setEnvVar('SANA_DEMO_PASSWORD', null);
        parent::tearDown();
    }

    /** Setea/limpia una env en las tres fuentes que lee env() (igual que UserSeederTest). */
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
     * Siembra deps (permisos + roles + operadores) y recien despues los drivers. Asi
     * el RED falla por seeder inexistente, no por deps ausentes.
     */
    private function seedDriversWithDeps(): void
    {
        $this->setEnvVar('SANA_DEMO_PASSWORD', 'demo-secret-test');
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(OperatorSeeder::class);
        $this->seed(DriverSeeder::class);
    }

    private function operatorByCuit(string $cuit): Operator
    {
        return Operator::where('cuit', $cuit)->firstOrFail();
    }

    /**
     * ¿El user puede $permission DENTRO del team del operador? Instancia FRESCA por la
     * cache de la relacion roles (leccion de UserSeederTest).
     */
    private function userCanInOperator(int $userId, int $operatorId, string $permission): bool
    {
        $registrar = app(PermissionRegistrar::class);
        $previous = $registrar->getPermissionsTeamId();
        $registrar->setPermissionsTeamId($operatorId);

        $user = User::find($userId);
        $can = $user->can($permission);

        $registrar->setPermissionsTeamId($previous);

        return $can;
    }

    #[Test]
    public function siembra_8_drivers_en_a_y_3_en_b(): void
    {
        $this->seedDriversWithDeps();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $opB = $this->operatorByCuit(self::OPERATOR_B_CUIT);

        $this->assertSame(
            self::EXPECTED_A,
            Driver::where('operator_id', $opA->id)->count(),
            'el Operador A debe tener 8 choferes demo'
        );
        $this->assertSame(
            self::EXPECTED_B,
            Driver::where('operator_id', $opB->id)->count(),
            'el Operador B debe tener 3 choferes demo (aislamiento multi-tenant)'
        );
    }

    #[Test]
    public function el_operador_a_cubre_los_tres_estados(): void
    {
        $this->seedDriversWithDeps();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $estados = Driver::where('operator_id', $opA->id)->pluck('status')->unique()->all();

        $this->assertEqualsCanonicalizing(
            ['active', 'on_leave', 'inactive'],
            $estados,
            'los 8 choferes de A deben cubrir los 3 estados del enum'
        );
    }

    #[Test]
    public function cada_driver_tiene_user_recolector_activo_en_su_operador(): void
    {
        $this->seedDriversWithDeps();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);

        Driver::where('operator_id', $opA->id)->get()->each(function (Driver $driver) use ($opA): void {
            // Membresia ACTIVA del user en el operador del driver.
            $this->assertDatabaseHas('operator_user', [
                'user_id' => $driver->user_id,
                'operator_id' => $opA->id,
                'status' => 'active',
            ]);

            // Rol Recolector anclado: puede PICKUP_CREATE en el operador.
            $this->assertTrue(
                $this->userCanInOperator($driver->user_id, $opA->id, Permissions::PICKUP_CREATE),
                "el user del chofer {$driver->uuid} debe ser Recolector activo en su operador"
            );
        });
    }

    #[Test]
    public function los_user_id_no_se_repiten_por_operador(): void
    {
        $this->seedDriversWithDeps();

        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $userIds = Driver::where('operator_id', $opA->id)->pluck('user_id');

        $this->assertSame(
            $userIds->count(),
            $userIds->unique()->count(),
            'los user_id de los choferes de A no se repiten (unique scoped operator_id+user_id)'
        );
    }

    #[Test]
    public function es_idempotente(): void
    {
        $this->seedDriversWithDeps();
        $this->seed(DriverSeeder::class); // segunda corrida

        $this->assertSame(
            self::EXPECTED_A + self::EXPECTED_B,
            Driver::count(),
            'los choferes demo no se duplican en una segunda corrida'
        );

        // Tampoco se duplican los users demo de chofer (firstOrCreate por email).
        $opA = $this->operatorByCuit(self::OPERATOR_A_CUIT);
        $userIds = Driver::where('operator_id', $opA->id)->pluck('user_id');
        $this->assertSame($userIds->count(), $userIds->unique()->count(), 'sin user_id duplicados tras re-seed');
    }

    #[Test]
    public function no_genera_audits(): void
    {
        $this->seedDriversWithDeps();

        // withoutAuditing efectivo: el seed no deja rastro en audits.
        $this->assertDatabaseCount('audits', 0);
    }

    #[Test]
    public function fail_fast_sin_demo_password(): void
    {
        // SIN SANA_DEMO_PASSWORD el seeder DEBE lanzar y NO crear choferes.
        $this->seed(PermissionSeeder::class);
        $this->seed(RoleSeeder::class);
        $this->seed(OperatorSeeder::class);
        $this->setEnvVar('SANA_DEMO_PASSWORD', null);

        $caught = false;
        try {
            $this->seed(DriverSeeder::class);
        } catch (\RuntimeException $e) {
            $caught = true;
            $this->assertStringContainsString('SANA_DEMO_PASSWORD', $e->getMessage());
        }

        $this->assertTrue($caught, 'sin SANA_DEMO_PASSWORD el seeder debe fallar (fail-fast)');
        $this->assertDatabaseCount('drivers', 0);
    }
}
