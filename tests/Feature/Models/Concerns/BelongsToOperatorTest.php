<?php

namespace Tests\Feature\Models\Concerns;

use App\Exceptions\CrossTenantAssignmentException;
use App\Models\Concerns\BelongsToOperator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BelongsToOperatorTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('test_items', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('operator_id')->nullable();
            $table->string('name');
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        $this->app->forgetInstance(\App\Models\Operator::class);
        Schema::dropIfExists('test_items');
        parent::tearDown();
    }

    private function bindOperator(int $id): void
    {
        $op     = new \stdClass();
        $op->id = $id;
        $this->app->instance(\App\Models\Operator::class, $op);
    }

    #[Test]
    public function auto_sets_operator_id_on_creating(): void
    {
        $this->bindOperator(99);

        $item = BelongsToOperatorTestItem::create(['name' => 'Acme']);

        $this->assertSame(99, $item->operator_id);
    }

    #[Test]
    public function global_scope_filters_by_active_operator(): void
    {
        DB::table('test_items')->insert([
            ['operator_id' => 1, 'name' => 'Op1 item', 'created_at' => now(), 'updated_at' => now()],
            ['operator_id' => 2, 'name' => 'Op2 item', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->bindOperator(1);

        $results = BelongsToOperatorTestItem::all();

        $this->assertCount(1, $results);
        $this->assertSame('Op1 item', $results->first()->name);
    }

    #[Test]
    public function global_scope_can_be_bypassed_for_cross_tenant_queries(): void
    {
        DB::table('test_items')->insert([
            ['operator_id' => 1, 'name' => 'Op1 item', 'created_at' => now(), 'updated_at' => now()],
            ['operator_id' => 2, 'name' => 'Op2 item', 'created_at' => now(), 'updated_at' => now()],
        ]);

        $this->bindOperator(1);

        $results = BelongsToOperatorTestItem::withoutGlobalScope('operator')->get();

        $this->assertCount(2, $results);
    }

    // ========================================================================
    // ADR-0016 — Precedencia de operator_id (alcance ciclo #2: N3 + N4-sin-contexto).
    //
    //   RED de este ciclo (introducen el comportamiento nuevo = las excepciones):
    //     (b) n4_sin_operator_bindeado_ni_explicito_tira_excepcion
    //     (d) n3_operator_bindeado_con_explicito_distinto_tira_excepcion
    //
    //   Caracterización / regresión (el trait YA los satisface; NO son RED):
    //     (a) n4_respeta_operator_id_explicito_sin_operator_bindeado
    //     (c) n3_operator_bindeado_con_explicito_igual_usa_el_bindeado
    //   Se mantienen para que la reescritura del hook NO reintroduzca un pisado/nuleo
    //   indebido del operator_id explícito.
    //
    // La rama N4-PADRE (herencia + guardrail explícito≠padre) es deuda y NO se testea acá.
    // ========================================================================

    #[Test]
    public function n4_respeta_operator_id_explicito_sin_operator_bindeado(): void
    {
        // N4 (ADR-0016): fuera de request, el explícito por código gana.
        $this->app->forgetInstance(\App\Models\Operator::class);

        $item = BelongsToOperatorTestItem::create(['name' => 'Explicit', 'operator_id' => 7]);

        $this->assertSame(7, $item->operator_id, 'sin bindeado, el operator_id explícito debe respetarse');
    }

    #[Test]
    public function n4_sin_operator_bindeado_ni_explicito_tira_excepcion(): void
    {
        // N4 (ADR-0016): sin contexto ni padre → excepción, NO null en silencio.
        $this->app->forgetInstance(\App\Models\Operator::class);

        $this->expectException(CrossTenantAssignmentException::class);

        BelongsToOperatorTestItem::create(['name' => 'Huérfano']);
    }

    #[Test]
    public function n3_operator_bindeado_con_explicito_igual_usa_el_bindeado(): void
    {
        // N3 (ADR-0016): explícito == bindeado → ok, usa el bindeado.
        $this->bindOperator(5);

        $item = BelongsToOperatorTestItem::create(['name' => 'Coincide', 'operator_id' => 5]);

        $this->assertSame(5, $item->operator_id, 'explícito igual al bindeado debe persistir el bindeado');
    }

    #[Test]
    public function n3_operator_bindeado_con_explicito_distinto_tira_excepcion(): void
    {
        // N3 (ADR-0016): explícito != bindeado → intento cross-tenant → excepción.
        $this->bindOperator(5);

        $this->expectException(CrossTenantAssignmentException::class);

        BelongsToOperatorTestItem::create(['name' => 'CrossTenant', 'operator_id' => 9]);
    }
}

class BelongsToOperatorTestItem extends Model
{
    use BelongsToOperator;

    protected $table   = 'test_items';
    protected $guarded = [];
}
