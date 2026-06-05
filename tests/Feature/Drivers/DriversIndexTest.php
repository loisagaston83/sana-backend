<?php

namespace Tests\Feature\Drivers;

use App\Auth\Permissions;
use App\Models\Driver;
use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * GET /api/v1/drivers (U-1a) — lista los choferes del operador activo
 * (X-Operator-Id). Vive en el grupo auth:sanctum + resolve.operator y exige el
 * permiso driver.view via can: (Gate::authorize -> honra Gate::before del
 * super-admin, ADR-0020/0015).
 *
 * Igual que Generators/Vehicles, el aislamiento es por operator_id DIRECTO + el
 * global scope de BelongsToOperator: todos los choferes del operador activo se
 * listan, sin filtro de status.
 *
 * Cada item usa DriverResource liviano y plano: exactamente { uuid, first_name,
 * last_name, dni, email, license_class, license_expires_at, status }. `email` es el de
 * la persona vinculada (User), para el selector de chofer en el alta de rutas. Sin
 * license_number/phone/hazardous/weekly_days_off/notes ni el resto del user (van al
 * detalle), sin paginacion. Orden por last_name asc.
 *
 * Los drivers se crean con DriverFactory + override operator_id: la factory fabrica
 * un user inline distinto por llamada, asi que el unique (operator_id, user_id) se
 * satisface. El operator inline queda huerfano (inocuo bajo RefreshDatabase).
 *
 * RED de TDD: la ruta /drivers todavia NO esta registrada -> el happy path falla por
 * 404 (feature ausente), no por guard ni setup roto. Driver = SQLite :memory:.
 */
class DriversIndexTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    /**
     * Crea un Administrativo con driver.view, miembro activo de $op. Devuelve el User.
     */
    private function makeAdminWithDriverView(Operator $op): User
    {
        $admin = User::factory()->create();
        $this->addMembership($admin, $op, 'active');
        $this->assignRoleInOperator($admin, $op, 'admin', [Permissions::DRIVER_VIEW]);

        return $admin;
    }

    /**
     * Super-admin GLOBAL (clon del helper de VehiclesIndexTest).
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

    /**
     * Crea un Driver anclado al operador. DriverFactory fabrica user inline distinto
     * por llamada; override operator_id lo ancla a $op.
     *
     * @param  array<string, mixed>  $overrides
     */
    private function makeDriver(Operator $op, array $overrides = []): Driver
    {
        return Driver::factory()->create(array_merge(['operator_id' => $op->id], $overrides));
    }

    #[Test]
    public function index_lista_choferes_del_operador_activo(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithDriverView($op);
        $this->makeDriver($op, ['last_name' => 'Acosta']);
        $this->makeDriver($op, ['last_name' => 'Benitez']);
        $this->makeDriver($op, ['last_name' => 'Castro']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/drivers', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonStructure(['data' => [['uuid', 'first_name', 'last_name', 'dni', 'email', 'license_class', 'license_expires_at', 'status']]]);

        // Resource plano: exactamente 8 claves (incluye email de la persona vinculada),
        // sin license_number/phone/resto del user/etc.
        $item = $response->json('data.0');
        $this->assertEqualsCanonicalizing(
            ['uuid', 'first_name', 'last_name', 'dni', 'email', 'license_class', 'license_expires_at', 'status'],
            array_keys($item)
        );
    }

    #[Test]
    public function index_aisla_por_tenant(): void
    {
        $opA = $this->createOperator('Operador A');
        $opB = $this->createOperator('Operador B');
        $admin = $this->makeAdminWithDriverView($opA);

        $this->makeDriver($opA, ['last_name' => 'DeA']);
        $delB = $this->makeDriver($opB, ['last_name' => 'DeB']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/drivers', ['X-Operator-Id' => $opA->uuid]);

        $response->assertOk();
        $uuids = collect($response->json('data'))->pluck('uuid');
        $this->assertFalse($uuids->contains($delB->uuid), 'el chofer de B NO debe aparecer en el index de A');
    }

    #[Test]
    public function index_ordena_por_last_name(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithDriverView($op);
        // Insercion en orden NO alfabetico a proposito.
        $this->makeDriver($op, ['last_name' => 'Zarate']);
        $this->makeDriver($op, ['last_name' => 'Acosta']);
        $this->makeDriver($op, ['last_name' => 'Medina']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/drivers', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk();
        $apellidos = collect($response->json('data'))->pluck('last_name')->all();
        $this->assertSame(['Acosta', 'Medina', 'Zarate'], $apellidos, 'el index debe ordenar por last_name asc');
    }

    #[Test]
    public function index_serializa_todos_los_estados(): void
    {
        $op = $this->createOperator('Operador A');
        $admin = $this->makeAdminWithDriverView($op);
        $this->makeDriver($op, ['last_name' => 'Activo', 'status' => 'active']);
        $this->makeDriver($op, ['last_name' => 'Licencia', 'status' => 'on_leave']);
        $this->makeDriver($op, ['last_name' => 'Inactivo', 'status' => 'inactive']);

        $response = $this->actingAs($admin, 'sanctum')
            ->getJson('/api/v1/drivers', ['X-Operator-Id' => $op->uuid]);

        $response->assertOk()->assertJsonCount(3, 'data');
        $estados = collect($response->json('data'))->pluck('status')->all();
        $this->assertEqualsCanonicalizing(
            ['active', 'on_leave', 'inactive'],
            $estados,
            'el index lista todos los estados, sin filtrar por status'
        );
    }

    #[Test]
    public function index_requiere_permiso_driver_view(): void
    {
        $op = $this->createOperator('Operador A');
        $user = User::factory()->create();
        $this->addMembership($user, $op, 'active');
        // Rol sin driver.view (Recolector).
        $this->assignRoleInOperator($user, $op, 'Recolector', [Permissions::ROUTE_VIEW_OWN]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/drivers', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function index_super_admin_pasa_authz(): void
    {
        // can:driver.view va por Gate::authorize -> Gate::before concede al super-admin
        // (ADR-0020/0015). Se siembra membresia activa SOLO en este test para superar
        // la capa de tenancy (resolve.operator).
        $super = $this->makeSuperAdmin();
        $op = $this->createOperator('Operador SA');
        $this->addMembership($super, $op, 'active');

        $this->actingAs($super, 'sanctum')
            ->getJson('/api/v1/drivers', ['X-Operator-Id' => $op->uuid])
            ->assertOk();
    }

    #[Test]
    public function index_sin_header_operator_devuelve_400(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/drivers')
            ->assertStatus(400);
    }

    #[Test]
    public function index_sin_membresia_activa_devuelve_403(): void
    {
        $user = User::factory()->create();
        $op = $this->createOperator('Sin membresia');

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/v1/drivers', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(403);
    }

    #[Test]
    public function index_sin_autenticacion_devuelve_401(): void
    {
        $op = $this->createOperator();

        $this->getJson('/api/v1/drivers', ['X-Operator-Id' => $op->uuid])
            ->assertStatus(401);
    }
}
