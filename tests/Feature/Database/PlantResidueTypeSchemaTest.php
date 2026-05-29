<?php

namespace Tests\Feature\Database;

use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Schema test de `plant_residue_type` (T01-M, pivot puro M:N — tabla
 * #14 del orden FK).
 *
 * ESPEJO EXACTO de `vehicle_residue_type` (T01-K). El spec lo declara
 * explícito: "Espejo de `vehicle_residue_type`" (data-model.md L446).
 * Mismas decisiones, mismos patrones, sin variaciones:
 *
 *  - Patrón 14 (pivot puro M:N): solo dos FK + PK compuesta. Sin
 *    surrogate id, sin operator_id denormalizado, sin timestamps.
 *  - Patrón 15 (FK hacia catálogo global con restrictOnDelete):
 *    residue_types es catálogo compartido sin SoftDeletes; su baja real
 *    es active=false, no DELETE. Cascade barrería capacidades de plantas
 *    en silencio; restrict fuerza limpieza explícita.
 *  - Patrón 10 sabor 3: padre (plants) con SoftDeletes / pivot sin
 *    SoftDeletes. Soft delete del plant es UPDATE deleted_at — no
 *    dispara cascade — el pivot queda intacto (consistente: si se
 *    reactiva la planta, sus capacidades siguen ahí).
 *
 * Decisiones por paridad estricta con vehicle_residue_type (firmadas en
 * gate humano T01-M Q9/Q10):
 *  - plant_id: cascadeOnDelete (pata dominio, patrón 10 sabor 3).
 *  - residue_type_id: restrictOnDelete (pata catálogo, patrón 15).
 *  - SIN operator_id: plant_id ya scopea por tenant transitivamente
 *    vía plants.operator_id.
 *  - SIN timestamps: pivot mínimo. Nota: Plant ES Auditable a nivel
 *    modelo desde REGLA-029 (commit e655a7f), pero el sync de
 *    plant_residue_type NO queda auditado por reflejo (owen-it no audita
 *    belongsToMany). Decisión aceptada (gate Q10): respetar spec
 *    literal, no agregar timestamps.
 *
 * Driver de tests = SQLite :memory: con foreign_keys=ON.
 */
class PlantResidueTypeSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'plant_residue_type';

    private function foreignKeyEnforcementActive(): bool
    {
        if (DB::connection()->getDriverName() !== 'sqlite') {
            return true;
        }

        return (bool) DB::selectOne('PRAGMA foreign_keys')->foreign_keys;
    }

    private function makeOperator(string $cuit = '30-99999999-1'): int
    {
        return DB::table('operators')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'business_name' => 'Test Operator',
            'cuit' => $cuit,
            'default_timezone' => 'America/Argentina/Buenos_Aires',
            'default_currency' => 'ARS',
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makePlant(int $operatorId, string $name = 'Planta La Rioja'): int
    {
        return DB::table('plants')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'operator_id' => $operatorId,
            'name' => $name,
            'address_street' => 'Av. Test',
            'address_number' => '1234',
            'address_city' => 'La Rioja',
            'address_province' => 'La Rioja',
            'latitude' => -29.4135000,
            'longitude' => -66.8568000,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeResidueType(string $code = 'A'): int
    {
        // Copiado sin cambios del helper de VehicleResidueTypeSchemaTest
        // (residue_types no cambió desde T01-A / T01-K).
        return DB::table('residue_types')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'code' => $code,
            'name' => "Residuo Tipo $code",
            'color_code' => 'red',
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    // ========================================================================
    // CAPA 1 — Estructura: columnas presentes y ausencias firmadas
    // ========================================================================

    #[Test]
    public function test_table_has_expected_columns(): void
    {
        // Solo las DOS FK. Sin id, sin operator_id, sin timestamps.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'plant_residue_type debe existir como tabla'
        );

        $this->assertTrue(
            Schema::hasColumns(self::TABLE, [
                'plant_id', 'residue_type_id',
            ]),
            'faltan columnas esperadas en plant_residue_type'
        );
    }

    #[Test]
    public function test_table_has_no_surrogate_id(): void
    {
        // Patrón 14: PK compuesta, sin surrogate id. Si alguien suma
        // ->id() por error, este test caza la regresión.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'plant_residue_type debe existir como tabla'
        );

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'id'),
            'plant_residue_type NO debe tener id surrogate — PK compuesta (patrón 14)'
        );
    }

    #[Test]
    public function test_table_has_no_operator_id(): void
    {
        // Q10 firmada: pivot puro recorrido vía padre ya scopeado por
        // tenant. residue_types es catálogo global; plant_id resuelve
        // el tenant transitivamente vía plants.operator_id.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'plant_residue_type debe existir como tabla'
        );

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'operator_id'),
            'plant_residue_type NO debe tener operator_id — scope vía plant_id transitivamente'
        );
    }

    #[Test]
    public function test_table_has_no_timestamps(): void
    {
        // Q10 firmada: pivot mínimo. Plant ES Auditable a nivel modelo
        // desde REGLA-029 (commit e655a7f), pero el sync de este pivot
        // NO queda auditado por reflejo (owen-it no audita belongsToMany).
        // Decisión: respetar spec literal, no agregar timestamps por compensar.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'plant_residue_type debe existir como tabla'
        );

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'created_at'),
            'plant_residue_type NO debe tener created_at'
        );
        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'updated_at'),
            'plant_residue_type NO debe tener updated_at'
        );
    }

    // ========================================================================
    // CAPA 2 — PK compuesta (patrón 14): tres caras
    // ========================================================================

    #[Test]
    public function test_duplicate_pair_violates_pk(): void
    {
        // (p1, r1) dos veces → violación de PK compuesta. Garantiza que
        // el sync de Laravel no inserte duplicados accidentales.
        $opId = $this->makeOperator();
        $pId = $this->makePlant($opId);
        $rtId = $this->makeResidueType('A');

        DB::table(self::TABLE)->insert([
            'plant_id' => $pId,
            'residue_type_id' => $rtId,
        ]);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert([
                'plant_id' => $pId,
                'residue_type_id' => $rtId,
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'PK compuesta (plant_id, residue_type_id) debe bloquear duplicados'
        );
    }

    #[Test]
    public function test_same_plant_different_residue_type_allowed(): void
    {
        // (p1, r1) + (p1, r2) → una planta puede tratar múltiples tipos
        // de residuo. Caso de uso central de M:N.
        $opId = $this->makeOperator();
        $pId = $this->makePlant($opId);
        $rtA = $this->makeResidueType('A');
        $rtB = $this->makeResidueType('B');

        DB::table(self::TABLE)->insert(['plant_id' => $pId, 'residue_type_id' => $rtA]);
        DB::table(self::TABLE)->insert(['plant_id' => $pId, 'residue_type_id' => $rtB]);

        $count = DB::table(self::TABLE)->where('plant_id', $pId)->count();
        $this->assertSame(2, $count, 'una planta debe poder tener N residue_types asignados');
    }

    #[Test]
    public function test_same_residue_type_different_plant_allowed(): void
    {
        // (p1, r1) + (p2, r1) → un tipo de residuo puede estar en
        // múltiples plantas. Otra cara de M:N.
        $opId = $this->makeOperator();
        $p1 = $this->makePlant($opId, 'Planta Norte');
        $p2 = $this->makePlant($opId, 'Planta Sur');
        $rtId = $this->makeResidueType('A');

        DB::table(self::TABLE)->insert(['plant_id' => $p1, 'residue_type_id' => $rtId]);
        DB::table(self::TABLE)->insert(['plant_id' => $p2, 'residue_type_id' => $rtId]);

        $count = DB::table(self::TABLE)->where('residue_type_id', $rtId)->count();
        $this->assertSame(2, $count, 'un residue_type debe poder estar en N plantas');
    }

    // ========================================================================
    // CAPA 3 — Cascade pata dominio (patrón 10 sabor 3)
    // ========================================================================

    #[Test]
    public function test_force_delete_plant_cascades_pivot(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // forceDelete físico de la plant (escenario extraordinario
        // GDPR/cleanup) → cascade limpia el pivot. El pivot no tiene
        // sentido sin la plant.
        $opId = $this->makeOperator();
        $pId = $this->makePlant($opId);
        $rtId = $this->makeResidueType('A');
        DB::table(self::TABLE)->insert(['plant_id' => $pId, 'residue_type_id' => $rtId]);

        $this->assertDatabaseHas(self::TABLE, ['plant_id' => $pId, 'residue_type_id' => $rtId]);

        DB::table('plants')->where('id', $pId)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['plant_id' => $pId]);
    }

    #[Test]
    public function test_soft_delete_plant_does_not_remove_pivot(): void
    {
        // Patrón 10 sabor 3: padre con SoftDeletes, pivot sin SoftDeletes.
        // UPDATE deleted_at en la plant NO dispara cascade. El pivot
        // queda intacto — comportamiento deseado: si se reactiva la
        // plant, sus capacidades siguen ahí. No requiere FK guard.
        $opId = $this->makeOperator();
        $pId = $this->makePlant($opId);
        $rtId = $this->makeResidueType('A');
        DB::table(self::TABLE)->insert(['plant_id' => $pId, 'residue_type_id' => $rtId]);

        DB::table('plants')->where('id', $pId)->update(['deleted_at' => now()]);

        $this->assertDatabaseHas(self::TABLE, [
            'plant_id' => $pId,
            'residue_type_id' => $rtId,
        ]);
    }

    // ========================================================================
    // CAPA 4 — Restrict pata catálogo (patrón 15)
    // ========================================================================

    #[Test]
    public function test_delete_residue_type_in_use_is_restricted(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // Patrón 15 — el test estrella del archivo, reaplicado de T01-K.
        //
        // residue_types es catálogo global sin SoftDeletes (T01-A). Su
        // baja real es active=false, NO DELETE. Si la FK fuera
        // cascadeOnDelete, borrar accidentalmente un tipo en uso
        // limpiaría capacidades de plantas en silencio sin auditoría.
        // restrictOnDelete fuerza limpieza explícita previa.
        //
        // Baseline FUERA del try: el insert del pivot establece el
        // "en uso". El try captura el DELETE del catálogo.
        $opId = $this->makeOperator();
        $pId = $this->makePlant($opId);
        $rtId = $this->makeResidueType('A');
        DB::table(self::TABLE)->insert(['plant_id' => $pId, 'residue_type_id' => $rtId]);

        $threw = false;
        try {
            DB::table('residue_types')->where('id', $rtId)->delete();
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'residue_type EN USO debe estar protegido por restrictOnDelete (patrón 15)'
        );
        // La fila del catálogo y la del pivot deben seguir intactas.
        $this->assertDatabaseHas('residue_types', ['id' => $rtId]);
        $this->assertDatabaseHas(self::TABLE, ['plant_id' => $pId, 'residue_type_id' => $rtId]);
    }

    #[Test]
    public function test_delete_unused_residue_type_is_allowed(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // Precondición (fix del pass-engañoso aprendido en T01-K): si la
        // tabla pivot no existe, este test no aporta señal al RED — el
        // residue_type se puede crear/borrar sin tocar plant_residue_type.
        // La precondición fuerza dependencia del schema bajo test.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'plant_residue_type debe existir como tabla'
        );

        // Contracara del patrón 15: restrict SOLO bloquea tipos en uso.
        // Un residue_type sin referencias en el pivot puede borrarse
        // físicamente sin trabarse.
        $rtId = $this->makeResidueType('Z');  // creado pero no referenciado

        $this->assertDatabaseHas('residue_types', ['id' => $rtId]);

        DB::table('residue_types')->where('id', $rtId)->delete();

        $this->assertDatabaseMissing('residue_types', ['id' => $rtId]);
    }
}
