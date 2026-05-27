<?php

namespace Tests\Feature\Models\Concerns;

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
}

class BelongsToOperatorTestItem extends Model
{
    use BelongsToOperator;

    protected $table   = 'test_items';
    protected $guarded = [];
}
