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
 * Schema test de `vehicle_residue_type` (T01-K, pivot puro M:N — tabla
 * #11 del orden FK).
 *
 * PRIMER PIVOT PURO del proyecto. Hasta acá el único pivot con migración
 * propia era `operator_user` (T01-F) — pero NO es puro: tiene `id`,
 * `joined_at`, `status`, `timestamps`, `unique compuesto` (no PK
 * compuesta). Aquel es pivot enriquecido; este es pivot mínimo. Sin
 * antecedente directo en el proyecto.
 *
 * Patrones NUEVOS que materializa T01-K (aprobados en gate humano):
 *
 *  - Patrón 14 — Pivot puro M:N con PK compuesta:
 *      $table->primary(['col1','col2'])
 *      Sin surrogate id. Sin timestamps. Sin operator_id denormalizado.
 *      Solo las dos FK.
 *
 *  - Patrón 15 — FK hacia catálogo global (protección con restrictOnDelete):
 *      residue_types es catálogo compartido sin operator_id ni SoftDeletes
 *      (T01-A). Su baja real es active=false, no DELETE. Si la FK fuera
 *      cascadeOnDelete, borrar accidentalmente un tipo en uso barrería
 *      capacidades de vehículos en silencio. restrictOnDelete fuerza
 *      limpieza explícita previa.
 *
 * Cascade asimétrico por pata (consecuencia de combinar 14 + 15):
 *  - vehicle_id → vehicles: cascadeOnDelete (pata dominio, paridad con
 *    T01-I/J — el pivot no tiene sentido sin el vehicle).
 *  - residue_type_id → residue_types: restrictOnDelete (pata catálogo,
 *    patrón 15).
 *
 * Patrón 10 sabor 3 reaplicado: padre vehicle tiene SoftDeletes propio,
 * pivot no. Soft delete del vehicle = UPDATE deleted_at, no dispara
 * cascade. El pivot queda intacto (lo que es consistente: si se
 * "reactiva" el vehicle, sus capacidades siguen ahí).
 *
 * Decisiones de Q6/Q8 firmadas en gate:
 *  - Q6 (operator_id denormalizado en pivot): NO. residue_types es
 *    global; vehicle_id ya scopea por tenant transitivamente vía
 *    vehicles.operator_id. Sin caso de uso para query "todos los pivots
 *    del operador X" en SANA-1.
 *  - Q8 (timestamps en pivot): NO. La auditoría del sync vive en la
 *    tabla `audits` vía Auditable trait en Vehicle (T03-I).
 *
 * Driver de tests = SQLite :memory: con foreign_keys=ON. PK compuesta,
 * cascadeOnDelete y restrictOnDelete se enforzan.
 */
class VehicleResidueTypeSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'vehicle_residue_type';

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

    private function makeVehicle(int $operatorId, string $plate = 'AB123CD'): int
    {
        return DB::table('vehicles')->insertGetId([
            'uuid' => (string) Str::uuid(),
            'operator_id' => $operatorId,
            'plate' => $plate,
            'brand' => 'Toyota',
            'model' => 'Hilux',
            'year' => 2020,
            'vehicle_type' => 'pickup',
            'max_capacity_kg' => 1000.00,
            'allowed_states' => null,
            'caa_number' => null,
            'caa_expires_at' => null,
            'insurance_expires_at' => null,
            'vtv_expires_at' => null,
            'status' => 'active',
            'notes' => null,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function makeResidueType(string $code = 'A'): int
    {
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
            'vehicle_residue_type debe existir como tabla'
        );

        $this->assertTrue(
            Schema::hasColumns(self::TABLE, [
                'vehicle_id', 'residue_type_id',
            ]),
            'faltan columnas esperadas en vehicle_residue_type'
        );
    }

    #[Test]
    public function test_table_has_no_surrogate_id(): void
    {
        // Patrón 14: PK compuesta, sin surrogate id. Si alguien suma
        // ->id() por error, este test caza la regresión.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'vehicle_residue_type debe existir como tabla'
        );

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'id'),
            'vehicle_residue_type NO debe tener id surrogate — PK compuesta (patrón 14)'
        );
    }

    #[Test]
    public function test_table_has_no_operator_id(): void
    {
        // Q6 firmada: pivot puro recorrido vía padre ya scopeado por
        // tenant. residue_types es catálogo global; vehicle_id resuelve
        // el tenant transitivamente vía vehicles.operator_id.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'vehicle_residue_type debe existir como tabla'
        );

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'operator_id'),
            'vehicle_residue_type NO debe tener operator_id — scope vía vehicle_id transitivamente'
        );
    }

    #[Test]
    public function test_table_has_no_timestamps(): void
    {
        // Q8 firmada: pivot mínimo. Auditoría del sync vive en la tabla
        // `audits` vía Auditable en Vehicle (T03-I), no en columnas
        // propias del pivot.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'vehicle_residue_type debe existir como tabla'
        );

        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'created_at'),
            'vehicle_residue_type NO debe tener created_at'
        );
        $this->assertFalse(
            Schema::hasColumn(self::TABLE, 'updated_at'),
            'vehicle_residue_type NO debe tener updated_at'
        );
    }

    // ========================================================================
    // CAPA 2 — PK compuesta (patrón 14): tres caras
    // ========================================================================

    #[Test]
    public function test_duplicate_pair_violates_pk(): void
    {
        // (v1, r1) dos veces → violación de PK compuesta. Es la única
        // forma de garantizar que el sync de Laravel no inserte
        // duplicados accidentales.
        $opId = $this->makeOperator();
        $vId = $this->makeVehicle($opId);
        $rtId = $this->makeResidueType('A');

        DB::table(self::TABLE)->insert([
            'vehicle_id' => $vId,
            'residue_type_id' => $rtId,
        ]);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert([
                'vehicle_id' => $vId,
                'residue_type_id' => $rtId,
            ]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue(
            $threw,
            'PK compuesta (vehicle_id, residue_type_id) debe bloquear duplicados'
        );
    }

    #[Test]
    public function test_same_vehicle_different_residue_type_allowed(): void
    {
        // (v1, r1) + (v1, r2) → un vehicle puede transportar múltiples
        // tipos de residuo. Caso de uso central de M:N.
        $opId = $this->makeOperator();
        $vId = $this->makeVehicle($opId);
        $rtA = $this->makeResidueType('A');
        $rtB = $this->makeResidueType('B');

        DB::table(self::TABLE)->insert(['vehicle_id' => $vId, 'residue_type_id' => $rtA]);
        DB::table(self::TABLE)->insert(['vehicle_id' => $vId, 'residue_type_id' => $rtB]);

        $count = DB::table(self::TABLE)->where('vehicle_id', $vId)->count();
        $this->assertSame(2, $count, 'un vehicle debe poder tener N residue_types asignados');
    }

    #[Test]
    public function test_same_residue_type_different_vehicle_allowed(): void
    {
        // (v1, r1) + (v2, r1) → un tipo de residuo puede estar en
        // múltiples vehicles. Otra cara de M:N.
        $opId = $this->makeOperator();
        $v1 = $this->makeVehicle($opId, 'AB100AA');
        $v2 = $this->makeVehicle($opId, 'AB200BB');
        $rtId = $this->makeResidueType('A');

        DB::table(self::TABLE)->insert(['vehicle_id' => $v1, 'residue_type_id' => $rtId]);
        DB::table(self::TABLE)->insert(['vehicle_id' => $v2, 'residue_type_id' => $rtId]);

        $count = DB::table(self::TABLE)->where('residue_type_id', $rtId)->count();
        $this->assertSame(2, $count, 'un residue_type debe poder estar en N vehicles');
    }

    // ========================================================================
    // CAPA 3 — Cascade pata dominio (patrón 10 sabor 3)
    // ========================================================================

    #[Test]
    public function test_force_delete_vehicle_cascades_pivot(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // forceDelete físico del vehicle (escenario extraordinario
        // GDPR/cleanup) → cascade limpia el pivot. El pivot no tiene
        // sentido sin el vehicle.
        $opId = $this->makeOperator();
        $vId = $this->makeVehicle($opId);
        $rtId = $this->makeResidueType('A');
        DB::table(self::TABLE)->insert(['vehicle_id' => $vId, 'residue_type_id' => $rtId]);

        $this->assertDatabaseHas(self::TABLE, ['vehicle_id' => $vId, 'residue_type_id' => $rtId]);

        DB::table('vehicles')->where('id', $vId)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['vehicle_id' => $vId]);
    }

    #[Test]
    public function test_soft_delete_vehicle_does_not_remove_pivot(): void
    {
        // Patrón 10 sabor 3: padre con SoftDeletes, pivot sin SoftDeletes.
        // UPDATE deleted_at en el vehicle NO dispara cascade. El pivot
        // queda intacto — comportamiento deseado para reactivación
        // eventual del vehicle. No requiere FK guard: es solo UPDATE.
        $opId = $this->makeOperator();
        $vId = $this->makeVehicle($opId);
        $rtId = $this->makeResidueType('A');
        DB::table(self::TABLE)->insert(['vehicle_id' => $vId, 'residue_type_id' => $rtId]);

        DB::table('vehicles')->where('id', $vId)->update(['deleted_at' => now()]);

        $this->assertDatabaseHas(self::TABLE, [
            'vehicle_id' => $vId,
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

        // Patrón 15 — el test estrella del archivo.
        //
        // residue_types es catálogo global sin SoftDeletes (T01-A). La
        // baja real del catálogo es active=false, NO DELETE. Si la FK
        // fuera cascadeOnDelete, borrar accidentalmente un tipo en uso
        // (operación admin DB, por ejemplo) limpiaría capacidades de
        // vehículos en silencio sin auditoría. restrictOnDelete fuerza
        // limpieza explícita previa.
        //
        // Baseline FUERA del try: el insert del pivot establece el
        // "en uso". El try captura el DELETE del catálogo.
        $opId = $this->makeOperator();
        $vId = $this->makeVehicle($opId);
        $rtId = $this->makeResidueType('A');
        DB::table(self::TABLE)->insert(['vehicle_id' => $vId, 'residue_type_id' => $rtId]);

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
        $this->assertDatabaseHas(self::TABLE, ['vehicle_id' => $vId, 'residue_type_id' => $rtId]);
    }

    #[Test]
    public function test_delete_unused_residue_type_is_allowed(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // Precondición: si la tabla pivot no existe, este test no aporta
        // señal al RED. La cobertura efectiva del patrón 15 requiere que
        // exista el pivot — sin él, el "restrict" no puede ser probado y
        // este test sería un pass engañoso. Marcarlo como dependiente
        // explícito de la tabla del archivo.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'vehicle_residue_type debe existir como tabla'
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
