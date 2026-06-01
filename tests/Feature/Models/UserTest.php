<?php

namespace Tests\Feature\Models;

use App\Models\Operator;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Test del modelo User (Ciclo 1 de auth) — HasUuid (deuda 2) + HasRoles (deuda 3).
 *
 * User es entidad GLOBAL (ADR-0017): extends Authenticatable, owen-it directo
 * (NO BaseAuditableModel), NO usa BelongsToOperator (pertenece N:N a operadores).
 * Este ciclo le agrega solo dos traits:
 *  - HasUuid: autogenera uuid en creating si viene vacío (hoy un User fuera de
 *    factory petaría por uuid NOT NULL — deuda 2).
 *  - HasRoles (Spatie, teams=true): roles por-operador vía team context.
 *
 * NO cubre la semántica del super-admin global (Ciclo 2). Acá solo: User es
 * capaz de autogenerar uuid y de tener roles por-team.
 *
 * Driver de tests = SQLite :memory: (phpunit.xml).
 */
class UserTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function uuid_se_autogenera_cuando_no_se_pasa(): void
    {
        // SIN uuid explícito y SIN factory (la factory setea uuid): ejercita el
        // hook HasUuid. En RED (sin el trait) revienta por uuid NOT NULL.
        $user = User::create([
            'name' => 'Sin Uuid',
            'email' => 'sinuuid@example.test',
            'password' => 'secret-hash',
        ]);

        $this->assertNotNull($user->uuid, 'uuid debe autogenerarse en el hook creating (HasUuid)');
        $this->assertTrue(Str::isUuid($user->uuid), 'uuid autogenerado debe tener formato válido');
    }

    #[Test]
    public function user_puede_recibir_y_consultar_rol(): void
    {
        $operator = Operator::create([
            'business_name' => 'Operador roles',
            'cuit' => '30-71270001-0',
        ]);
        $user = User::factory()->create();

        // Team context EXPLÍCITO al operador (Spatie teams=true): el rol y la
        // asignación viven dentro de ese team.
        app(PermissionRegistrar::class)->setPermissionsTeamId($operator->id);

        // Rol creado EN el team actual (Spatie completa team_id desde el contexto).
        $role = Role::create(['name' => 'recolector']);

        $user->assignRole($role);

        $this->assertTrue(
            $user->hasRole('recolector'),
            'el User debe tener el rol asignado dentro del team del operador (HasRoles + teams)'
        );
    }

    #[Test]
    public function locked_until_se_castea_a_carbon_al_releer_de_db(): void
    {
        // locked_until NO es fillable: se setea por asignación directa.
        $user = User::factory()->create();
        $user->locked_until = now()->addMinutes(15);
        $user->save();

        // Releer de DB con una instancia NUEVA: la instancia en memoria ya tiene
        // un Carbon aunque el cast no exista, daría falso verde. El cast solo se
        // evidencia al hidratar el atributo desde la fila.
        $fresh = User::find($user->id);

        $this->assertInstanceOf(
            \Carbon\CarbonInterface::class,
            $fresh->locked_until,
            'locked_until debe castearse a Carbon al hidratar desde DB (hoy es string)'
        );
    }
}
