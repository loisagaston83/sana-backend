<?php

namespace Tests\Feature\Models;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Test del método User::isGlobalSuperAdmin() (Ciclo 2 de B1 — refactor super-admin).
 *
 * RED de TDD: el método todavía NO existe en App\Models\User. Hoy la lógica de
 * "¿es super-admin global?" vive embebida como método PRIVADO de
 * AppServiceProvider; este ciclo la promueve a un método PÚBLICO del modelo. Acá
 * se fija solo el contrato del método: positivo (rol GLOBAL super-admin) y
 * negativo (user sin rol). La semántica cross-operador del Gate::before queda
 * cubierta por SuperAdminGateTest como guardrail de regresión, no se repite acá.
 *
 * Andamiaje clonado de SuperAdminGateTest (mismo TestCase + RefreshDatabase,
 * mismo patrón makeSuperAdmin: rol team_id=null anclado a un operador). La única
 * razón posible del rojo debe ser "el método no existe".
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 */
class UserSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private function registrar(): PermissionRegistrar
    {
        return app(PermissionRegistrar::class);
    }

    /**
     * Crea un User con el rol GLOBAL 'super-admin' (clon del helper de
     * SuperAdminGateTest). El ROL es global (roles.team_id = null), pero la
     * ASIGNACIÓN (model_has_roles) exige team_id NOT NULL, así que se ancla a un
     * operador cualquiera; isGlobalSuperAdmin() debe ser independiente del ancla.
     */
    private function makeSuperAdmin(): User
    {
        $user = User::factory()->create();

        $prev = $this->registrar()->getPermissionsTeamId();

        // Rol GLOBAL (roles.team_id = null): se crea con team context null.
        $this->registrar()->setPermissionsTeamId(null);
        $role = Role::findOrCreate('super-admin');

        // Asignación: pivot team_id NOT NULL → anclar a un operador cualquiera.
        $anchor = Operator::create([
            'business_name' => 'Operador ancla',
            'cuit' => '30-'.random_int(10000000, 99999999).'-0',
        ]);
        $this->registrar()->setPermissionsTeamId($anchor->id);
        $user->assignRole($role);

        $this->registrar()->setPermissionsTeamId($prev);

        return $user;
    }

    #[Test]
    public function super_admin_es_global(): void
    {
        $super = $this->makeSuperAdmin();

        $this->assertTrue($super->isGlobalSuperAdmin(), 'super-admin es global');
    }

    #[Test]
    public function usuario_comun_no_es_global(): void
    {
        $user = User::factory()->create();

        $this->assertFalse($user->isGlobalSuperAdmin(), 'usuario común no es global');
    }
}
