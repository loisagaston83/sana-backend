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
 * Schema test de `plants` (T01-M, tabla #13 del orden FK).
 *
 * Primera (y única en SANA-1) tabla del bounded context "Planta". La
 * entidad más "vainilla" del proyecto hasta acá — toda reaplicación de
 * patrones existentes, ningún patrón nuevo:
 *
 *  - Coordenadas decimal(10,7) NOT NULL (REGLA-040): paridad con
 *    generator_sucursales (T01-I), única tabla previa con coordenadas
 *    WGS84.
 *  - active boolean default true: patrón 5.5 en variante boolean
 *    (paridad con sucursales y responsibles).
 *  - SoftDeletes propio (REGLA-031): molde generators/sucursales/
 *    vehicles/drivers. Convive ortogonalmente con `active` — active=false
 *    es pausa operativa, deleted_at es baja administrativa.
 *  - Gate 1 SIMPLE: operator_id FK directa, cascadeOnDelete (paridad con
 *    vehicles/drivers).
 *
 * SIN enums (a diferencia de generators/vehicles/drivers): solo active
 * boolean. Por lo tanto este archivo NO tiene ningún test
 * *_rejects_invalid_value_on_mysql — el RED no debería tener skips.
 *
 * SIN documentación regulatoria a nivel schema (no CAA, no habilitación,
 * no vencimientos). Si SANA-5 (recepciones) o futuros bounded contexts
 * exigen capturar habilitación municipal/provincial de plantas, se
 * agrega en migración posterior.
 *
 * SIN unique adicional a uuid (el spec literal solo declara uuid unique;
 * decisión de gate humano T01-M Q6: respetar literal, no bloquear
 * proactivamente duplicados de nombre por operador).
 *
 * SIN Auditable a nivel modelo (T03-K solo declara HasUuids,
 * BelongsToOperator, SoftDeletes — única entidad de dominio sin
 * Auditable en SANA-1). Esto NO afecta el schema; lo notamos para que
 * el sync de plant_residue_type no se considere "auditado vía Vehicle"
 * por reflejo.
 *
 * Driver de tests = SQLite :memory:. NOT NULL, UNIQUE, defaults y FK
 * se enforzan con foreign_keys=ON.
 */
class PlantsSchemaTest extends TestCase
{
    use RefreshDatabase;

    private const TABLE = 'plants';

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

    private function validPlantRow(int $operatorId, ?string $uuid = null, string $name = 'Planta La Rioja'): array
    {
        return [
            'uuid' => $uuid ?? (string) Str::uuid(),
            'operator_id' => $operatorId,
            'name' => $name,
            'address_street' => 'Av. Test',
            'address_number' => '1234',
            'address_city' => 'La Rioja',
            'address_province' => 'La Rioja',
            // Coordenadas WGS84 reales de La Rioja capital — solo para
            // que los valores sean plausibles, el schema solo enforza
            // decimal(10,7) NOT NULL.
            'latitude' => -29.4135000,
            'longitude' => -66.8568000,
            'active' => true,
            'created_at' => now(),
            'updated_at' => now(),
        ];
    }

    // ========================================================================
    // CAPA 1 — Estructura: columnas presentes
    // ========================================================================

    #[Test]
    public function test_table_has_expected_columns(): void
    {
        // 13 columnas físicas: 10 nominales + created_at + updated_at +
        // deleted_at. Precondición de tabla para que el RED sea claro.
        $this->assertTrue(
            Schema::hasTable(self::TABLE),
            'plants debe existir como tabla'
        );

        $this->assertTrue(
            Schema::hasColumns(self::TABLE, [
                'id', 'uuid', 'operator_id', 'name',
                'address_street', 'address_number',
                'address_city', 'address_province',
                'latitude', 'longitude', 'active',
                'created_at', 'updated_at', 'deleted_at',
            ]),
            'faltan columnas esperadas en plants'
        );
    }

    #[Test]
    public function test_uuid_is_unique(): void
    {
        $opId = $this->makeOperator();
        $uuid = (string) Str::uuid();

        // Baseline fuera del try: en RED falla acá por tabla inexistente.
        DB::table(self::TABLE)->insert($this->validPlantRow($opId, $uuid, 'Planta A'));

        $threw = false;
        try {
            // Mismo uuid, distinto name — la única violación posible es uuid
            // (plants NO tiene unique sobre name; decisión de gate Q6).
            DB::table(self::TABLE)->insert($this->validPlantRow($opId, $uuid, 'Planta B'));
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'uuid debe ser unique');
    }

    // ========================================================================
    // CAPA 2 — NOT NULL cross-driver (patrón 8)
    // ========================================================================

    #[Test]
    public function test_name_is_not_nullable(): void
    {
        $opId = $this->makeOperator();

        // Baseline válida fuera del try.
        DB::table(self::TABLE)->insert($this->validPlantRow($opId));

        $row = $this->validPlantRow($opId);
        unset($row['name']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'name es NOT NULL — insert sin name debe fallar');
    }

    #[Test]
    public function test_latitude_is_not_nullable(): void
    {
        $opId = $this->makeOperator();

        DB::table(self::TABLE)->insert($this->validPlantRow($opId));

        $row = $this->validPlantRow($opId);
        unset($row['latitude']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        // REGLA-040: coordenadas con 7 decimales OBLIGATORIAS. Paridad
        // con sucursales (T01-I): lat/long también NOT NULL ahí.
        $this->assertTrue($threw, 'latitude es NOT NULL (REGLA-040) — insert sin valor debe fallar');
    }

    #[Test]
    public function test_longitude_is_not_nullable(): void
    {
        $opId = $this->makeOperator();

        DB::table(self::TABLE)->insert($this->validPlantRow($opId));

        $row = $this->validPlantRow($opId);
        unset($row['longitude']);

        $threw = false;
        try {
            DB::table(self::TABLE)->insert($row);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'longitude es NOT NULL (REGLA-040) — insert sin valor debe fallar');
    }

    // ========================================================================
    // CAPA 3 — Default cross-driver (patrón 5.5 variante boolean)
    // ========================================================================

    #[Test]
    public function test_active_defaults_to_true(): void
    {
        $opId = $this->makeOperator();

        $row = $this->validPlantRow($opId);
        $uuid = $row['uuid'];
        unset($row['active']);  // omitir active para verificar default DB

        DB::table(self::TABLE)->insert($row);

        $value = DB::table(self::TABLE)->where('uuid', $uuid)->value('active');
        $this->assertTrue(
            (bool) $value,
            'active debe defaultear a true (cross-driver: SQLite/MySQL devuelven 1)'
        );
    }

    // ========================================================================
    // CAPA 4 — Cascade FK (Gate 1 simple)
    // ========================================================================

    #[Test]
    public function test_force_delete_operator_cascades_plants(): void
    {
        if (! $this->foreignKeyEnforcementActive()) {
            $this->markTestSkipped('FK enforcement not active on this driver/connection.');
        }

        // Gate 1 simple: plant cuelga directo del operator (paridad con
        // vehicles/drivers). cascadeOnDelete dispara en hard delete del
        // operator (escenario extraordinario GDPR/cleanup). Soft delete
        // propio del plant es independiente.
        $opId = $this->makeOperator();
        $row = $this->validPlantRow($opId);
        DB::table(self::TABLE)->insert($row);
        $pId = DB::table(self::TABLE)->where('uuid', $row['uuid'])->value('id');

        $this->assertDatabaseHas(self::TABLE, ['id' => $pId]);

        DB::table('operators')->where('id', $opId)->delete();

        $this->assertDatabaseMissing(self::TABLE, ['id' => $pId]);
    }
}
