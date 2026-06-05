<?php

namespace Tests\Unit\Trazabilidad;

use App\Models\Generator;
use App\Models\GeneratorSucursal;
use App\Models\Operator;
use App\Models\Pickup;
use App\Models\Plant;
use App\Models\Route;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\Concerns\InteractsWithOperators;
use Tests\TestCase;

/**
 * Máquina de estados de Pickup (SANA-4, Art. V). `status` NO es fillable: nace
 * 'pending' y solo cambia por métodos de dominio. `completed`/`cancelled` son
 * estados terminales inmutables.
 */
class PickupStateMachineTest extends TestCase
{
    use InteractsWithOperators;
    use RefreshDatabase;

    private function makePickup(): Pickup
    {
        $op = $this->createOperator('Operador SM');
        $plant = Plant::factory()->create(['operator_id' => $op->id]);
        $generator = Generator::factory()->forOperator($op)->create();
        $sucursal = GeneratorSucursal::factory()->create(['generator_id' => $generator->id]);
        $route = Route::factory()->inPlant($plant)->create();

        $this->app->instance(Operator::class, $op);

        // fresh(): el status nace del default DB ('pending'), no del insert → se relee.
        return Pickup::factory()->forRoute($route)->inSucursal($sucursal)->create()->fresh();
    }

    #[Test]
    public function nace_en_pending(): void
    {
        $this->assertSame(Pickup::STATUS_PENDING, $this->makePickup()->status);
    }

    #[Test]
    public function status_no_es_fillable(): void
    {
        $pickup = $this->makePickup();

        // Intento de mass-assign de status → ignorado (no fillable).
        $pickup->fill(['status' => Pickup::STATUS_COMPLETED]);

        $this->assertSame(Pickup::STATUS_PENDING, $pickup->status, 'status no debe cambiar por fill() — no es fillable');
    }

    #[Test]
    public function transiciona_pending_arrived_completed(): void
    {
        $pickup = $this->makePickup();

        $pickup->markArrived();
        $this->assertSame(Pickup::STATUS_ARRIVED, $pickup->fresh()->status);

        $pickup->complete();
        $fresh = $pickup->fresh();
        $this->assertSame(Pickup::STATUS_COMPLETED, $fresh->status);
        $this->assertTrue($fresh->isCompleted());
        $this->assertTrue($fresh->isImmutable());
    }

    #[Test]
    public function cancel_es_terminal_e_inmutable(): void
    {
        $pickup = $this->makePickup();

        $pickup->cancel();
        $fresh = $pickup->fresh();

        $this->assertSame(Pickup::STATUS_CANCELLED, $fresh->status);
        $this->assertTrue($fresh->isCancelled());
        $this->assertTrue($fresh->isImmutable(), 'cancelled es terminal inmutable (Art. V)');
        $this->assertFalse($fresh->isCompleted());
    }
}
