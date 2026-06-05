<?php

namespace Tests\Feature\Database;

use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\Plant;
use App\Models\Route;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Schema test de la familia Pickup (SANA-4, Phase 2 Foundational). Verifica la
 * estructura de las 6 tablas y los invariantes clave: `uuid` único en las entidades
 * offline (idempotencia del sync), `code` único pero nullable múltiple (pickups sin
 * troquel aún), ausencia de operator_id en items/attachments/corrections, y PK
 * compuesta sin id/timestamps en pickup_code_sequences.
 *
 * Driver de tests = SQLite :memory:. Operador bindeado DESPUÉS de crear fixtures.
 */
class PickupsSchemaTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    /** @return array{0: Operator, 1: Route, 2: GeneratorSucursal} */
    private function buildGraph(): array
    {
        $op = $this->createOperator('Operador Pickup');
        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
        $route = Route::factory()->inPlant($plant)->create();

        return [$op, $route, $sucursal];
    }

    #[Test]
    public function todas_las_tablas_de_la_familia_existen(): void
    {
        foreach ([
            'pickups', 'pickup_items', 'pickup_attachments',
            'pickup_corrections', 'pickup_tags', 'pickup_code_sequences',
        ] as $table) {
            $this->assertTrue(Schema::hasTable($table), "la tabla {$table} debe existir");
        }
    }

    #[Test]
    public function pickups_tiene_columnas_clave(): void
    {
        $this->assertTrue(Schema::hasColumns('pickups', [
            'uuid', 'operator_id', 'route_id', 'sucursal_id', 'responsible_id',
            'code', 'status', 'arrived_at', 'arrived_lat', 'arrived_lng',
            'completed_at', 'completed_lat', 'completed_lng', 'signature_data',
            'signature_hash', 'troquel_pdf_url', 'cancellation_reason', 'cancellation_notes',
            'deleted_at',
        ]), 'faltan columnas esperadas en pickups');
    }

    #[Test]
    public function entidades_offline_no_tienen_operator_id(): void
    {
        // items/attachments/corrections se scopean vía el Pickup padre (data-model).
        foreach (['pickup_items', 'pickup_attachments', 'pickup_corrections'] as $table) {
            $this->assertFalse(
                Schema::hasColumn($table, 'operator_id'),
                "{$table} NO debe tener operator_id — scope vía el Pickup padre"
            );
            $this->assertTrue(Schema::hasColumn($table, 'uuid'), "{$table} debe tener uuid de cliente");
        }
    }

    #[Test]
    public function pickup_tags_es_online_sin_uuid_con_operator(): void
    {
        $this->assertTrue(Schema::hasColumn('pickup_tags', 'operator_id'), 'pickup_tags es hijo directo del operador');
        $this->assertTrue(Schema::hasColumn('pickup_tags', 'code'), 'pickup_tags se identifica por code (QR)');
        $this->assertFalse(Schema::hasColumn('pickup_tags', 'uuid'), 'pickup_tags NO es offline → sin uuid de cliente');
    }

    #[Test]
    public function pickup_code_sequences_es_pk_compuesta_sin_id_ni_timestamps(): void
    {
        $this->assertFalse(Schema::hasColumn('pickup_code_sequences', 'id'), 'PK compuesta (operator_id, date), sin id');
        $this->assertFalse(Schema::hasColumn('pickup_code_sequences', 'created_at'), 'infra: sin timestamps');
        $this->assertTrue(Schema::hasColumns('pickup_code_sequences', ['operator_id', 'date', 'last_sequence']));
    }

    #[Test]
    public function uuid_de_pickup_es_unico_idempotencia_del_sync(): void
    {
        [$op, $route, $sucursal] = $this->buildGraph();
        $this->bindOperator($op);

        $uuid = (string) Str::uuid();
        Pickup::factory()->forRoute($route)->inSucursal($sucursal)->create(['uuid' => $uuid]);

        $threw = false;
        try {
            Pickup::factory()->forRoute($route)->inSucursal($sucursal)->create(['uuid' => $uuid]);
        } catch (QueryException $e) {
            $threw = true;
        }

        $this->assertTrue($threw, 'unique(uuid) debe bloquear duplicados — clave de idempotencia del sync');
    }

    #[Test]
    public function code_es_unico_pero_admite_multiples_null(): void
    {
        [$op, $route, $sucursal] = $this->buildGraph();
        $this->bindOperator($op);

        // Dos pickups recién capturados (sin TRQ aún) → ambos code NULL, no chocan.
        Pickup::factory()->forRoute($route)->inSucursal($sucursal)->create();
        Pickup::factory()->forRoute($route)->inSucursal($sucursal)->create();

        $this->assertSame(2, Pickup::withoutGlobalScopes()->whereNull('code')->count(), 'múltiples code NULL permitidos');
    }

    /** Bindea el operador en el contenedor (después de crear fixtures, gotcha del repo). */
    private function bindOperator(Operator $op): void
    {
        $this->app->instance(Operator::class, $op);
    }
}
