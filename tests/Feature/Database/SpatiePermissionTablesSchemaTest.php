<?php

namespace Tests\Feature\Database;

use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Schema verification para las 5 tablas de spatie/laravel-permission
 * publicadas en database/migrations/2026_05_27_193210_create_permission_tables.php
 * con teams mode habilitado (config('permission.teams') === true).
 *
 * Ancla el Hallazgo B (research.md): en teams mode, `team_id` va en `roles`,
 * `model_has_roles` y `model_has_permissions`, pero NO en `permissions`
 * (los permisos son globales al sistema). El pivot puro `role_has_permissions`
 * tampoco lleva team_id — la separación por team la enforza `roles.team_id`.
 *
 * Driver de tests = SQLite :memory: (phpunit.xml). No hay assertions
 * MySQL-only: la migración Spatie es cross-driver (sin enum, sin char fijo).
 * Las assertions de cascade y de PK compuesta requieren FKs activas; si
 * SQLite no las tiene activas el test se skippea (igual que en T01-F).
 *
 * No hay migración propia en T01-G — el test ancla el contrato del
 * vendor-published para detectar drift en composer updates futuros.
 */
class SpatiePermissionTablesSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSIONS = 'permissions';
    private const ROLES = 'roles';
    private const MODEL_HAS_PERMISSIONS = 'model_has_permissions';
    private const MODEL_HAS_ROLES = 'model_has_roles';
    private const ROLE_HAS_PERMISSIONS = 'role_has_permissions';

    private function foreignKeyEnforcementActive(): bool
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return true;
        }

        return (bool) DB::selectOne('PRAGMA foreign_keys')->foreign_keys;
    }

    /**
     * Inserta un role válido para teams mode y devuelve su id.
     * Usa DB::table directo — no hay Eloquent de Spatie cargado como fixture.
     */
    private function makeRole(int $teamId, string $name = 'Operador', string $guard = 'web'): int
    {
        return DB::table(self::ROLES)->insertGetId([
            'team_id' => $teamId,
            'name' => $name,
            'guard_name' => $guard,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    /**
     * Inserta un permission válido y devuelve su id.
     */
    private function makePermission(string $name = 'manifests.view', string $guard = 'web'): int
    {
        return DB::table(self::PERMISSIONS)->insertGetId([
            'name' => $name,
            'guard_name' => $guard,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ========================================================================
    // CAPA A — Schema anchors
    // ========================================================================

    #[Test]
    public function all_five_spatie_tables_exist(): void
    {
        $this->assertTrue(Schema::hasTable(self::PERMISSIONS), 'la tabla permissions debe existir');
        $this->assertTrue(Schema::hasTable(self::ROLES), 'la tabla roles debe existir');
        $this->assertTrue(Schema::hasTable(self::MODEL_HAS_PERMISSIONS), 'la tabla model_has_permissions debe existir');
        $this->assertTrue(Schema::hasTable(self::MODEL_HAS_ROLES), 'la tabla model_has_roles debe existir');
        $this->assertTrue(Schema::hasTable(self::ROLE_HAS_PERMISSIONS), 'la tabla role_has_permissions debe existir');
    }

    #[Test]
    public function permissions_has_standard_columns(): void
    {
        $this->assertTrue(
            Schema::hasColumns(self::PERMISSIONS, ['id', 'name', 'guard_name', 'created_at', 'updated_at']),
            'permissions debe tener las columnas estándar de Spatie'
        );
    }

    #[Test]
    public function permissions_does_NOT_have_team_id(): void
    {
        $this->assertFalse(
            Schema::hasColumn(self::PERMISSIONS, 'team_id'),
            'permissions NO debe tener team_id: en Spatie teams mode los permisos son globales al sistema, '
            .'no se scopean por team (Hallazgo B de research.md)'
        );
    }

    #[Test]
    public function roles_has_team_id_and_standard_columns(): void
    {
        $this->assertTrue(
            Schema::hasColumn(self::ROLES, 'team_id'),
            'roles SÍ debe tener team_id: en teams mode el rol vive scopeado por team, '
            .'lo que habilita roles homónimos por operador (Hallazgo B de research.md)'
        );

        $this->assertTrue(
            Schema::hasColumns(self::ROLES, ['id', 'team_id', 'name', 'guard_name', 'created_at', 'updated_at']),
            'roles debe tener las columnas estándar de Spatie más team_id'
        );
    }

    #[Test]
    public function model_has_roles_has_team_id_morph_columns_and_no_timestamps(): void
    {
        $this->assertTrue(
            Schema::hasColumns(self::MODEL_HAS_ROLES, ['role_id', 'model_type', 'model_id', 'team_id']),
            'model_has_roles debe tener role_id, las columnas morph y team_id'
        );

        $this->assertFalse(
            Schema::hasColumn(self::MODEL_HAS_ROLES, 'created_at'),
            'model_has_roles NO debe tener created_at (pivot sin timestamps)'
        );
        $this->assertFalse(
            Schema::hasColumn(self::MODEL_HAS_ROLES, 'updated_at'),
            'model_has_roles NO debe tener updated_at (pivot sin timestamps)'
        );
    }

    #[Test]
    public function model_has_permissions_has_team_id_morph_columns_and_no_timestamps(): void
    {
        $this->assertTrue(
            Schema::hasColumns(self::MODEL_HAS_PERMISSIONS, ['permission_id', 'model_type', 'model_id', 'team_id']),
            'model_has_permissions debe tener permission_id, las columnas morph y team_id'
        );

        $this->assertFalse(
            Schema::hasColumn(self::MODEL_HAS_PERMISSIONS, 'created_at'),
            'model_has_permissions NO debe tener created_at (pivot sin timestamps)'
        );
        $this->assertFalse(
            Schema::hasColumn(self::MODEL_HAS_PERMISSIONS, 'updated_at'),
            'model_has_permissions NO debe tener updated_at (pivot sin timestamps)'
        );
    }

    #[Test]
    public function role_has_permissions_has_only_pivot_columns(): void
    {
        $this->assertTrue(
            Schema::hasColumns(self::ROLE_HAS_PERMISSIONS, ['permission_id', 'role_id']),
            'role_has_permissions debe tener permission_id y role_id'
        );

        $this->assertFalse(
            Schema::hasColumn(self::ROLE_HAS_PERMISSIONS, 'created_at'),
            'role_has_permissions NO debe tener created_at (pivot puro sin timestamps)'
        );
        $this->assertFalse(
            Schema::hasColumn(self::ROLE_HAS_PERMISSIONS, 'updated_at'),
            'role_has_permissions NO debe tener updated_at (pivot puro sin timestamps)'
        );
    }

    #[Test]
    public function role_has_permissions_does_NOT_have_team_id(): void
    {
        $this->assertFalse(
            Schema::hasColumn(self::ROLE_HAS_PERMISSIONS, 'team_id'),
            'role_has_permissions NO debe tener team_id: el pivot puro role-permission '
            .'no se scopea por team — la separación la enforza roles.team_id'
        );
    }

    // ========================================================================
    // CAPA B — Invariantes funcionales
    // ========================================================================

    #[Test]
    public function roles_unique_compound_is_team_scoped(): void
    {
        // Caso 1: mismo nombre de rol en distintos teams es válido (lo central de teams mode).
        $this->makeRole(teamId: 1, name: 'Operador', guard: 'web');
        $this->makeRole(teamId: 2, name: 'Operador', guard: 'web');

        // Caso 2: repetir (team_id, name, guard_name) en mismo team debe fallar.
        $threw = false;
        try {
            $this->makeRole(teamId: 1, name: 'Operador', guard: 'web');
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'El unique compuesto (team_id, name, guard_name) debe rechazar duplicado exacto'
        );
    }

    #[Test]
    public function model_has_roles_pk_includes_team_id(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        $roleId = $this->makeRole(teamId: 1, name: 'TestRole');

        // Misma tupla (role_id, model_type, model_id) en distintos teams: ambos OK.
        DB::table(self::MODEL_HAS_ROLES)->insert([
            'team_id' => 1,
            'role_id' => $roleId,
            'model_type' => User::class,
            'model_id' => 1,
        ]);
        DB::table(self::MODEL_HAS_ROLES)->insert([
            'team_id' => 2,
            'role_id' => $roleId,
            'model_type' => User::class,
            'model_id' => 1,
        ]);

        // Repetir la primera tupla completa debe fallar por PK duplicada.
        $threw = false;
        try {
            DB::table(self::MODEL_HAS_ROLES)->insert([
                'team_id' => 1,
                'role_id' => $roleId,
                'model_type' => User::class,
                'model_id' => 1,
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'La PK compuesta (team_id, role_id, model_id, model_type) debe rechazar duplicado'
        );
    }

    #[Test]
    public function role_has_permissions_cascades_on_role_delete(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        $permissionId = $this->makePermission(name: 'manifests.view');
        $roleId = $this->makeRole(teamId: 1, name: 'CascadeRoleTest');

        DB::table(self::ROLE_HAS_PERMISSIONS)->insert([
            'permission_id' => $permissionId,
            'role_id' => $roleId,
        ]);

        $this->assertDatabaseHas(self::ROLE_HAS_PERMISSIONS, [
            'permission_id' => $permissionId,
            'role_id' => $roleId,
        ]);

        DB::table(self::ROLES)->where('id', $roleId)->delete();

        $this->assertDatabaseMissing(self::ROLE_HAS_PERMISSIONS, [
            'permission_id' => $permissionId,
            'role_id' => $roleId,
        ]);
    }

    #[Test]
    public function model_has_permissions_cascades_on_permission_delete(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        $permissionId = $this->makePermission(name: 'manifests.cascade-test');

        DB::table(self::MODEL_HAS_PERMISSIONS)->insert([
            'team_id' => 1,
            'permission_id' => $permissionId,
            'model_type' => User::class,
            'model_id' => 1,
        ]);

        $this->assertDatabaseHas(self::MODEL_HAS_PERMISSIONS, [
            'permission_id' => $permissionId,
            'model_type' => User::class,
            'model_id' => 1,
        ]);

        DB::table(self::PERMISSIONS)->where('id', $permissionId)->delete();

        $this->assertDatabaseMissing(self::MODEL_HAS_PERMISSIONS, [
            'permission_id' => $permissionId,
            'model_type' => User::class,
            'model_id' => 1,
        ]);
    }
}
