<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * receptions (SANA-5) — recepción en planta de la carga de un Pickup.
 *
 * Modelo de dos acciones (flujo SANA-5):
 *  - ABRIR (reception.create): vincula el Pickup `completed`, copia el peso declarado.
 *    Queda con `received_at` NULL = abierta, pendiente de pesar.
 *  - RECONCILIAR (reception.reconcile): registra `received_weight_kg`, el servidor calcula
 *    `discrepancy_pct` (signed) y `discrepancy_flagged` por umbrales (5%/15%, configurables),
 *    sella `received_at` y `received_by_user_id`.
 *
 * Una recepción por Pickup (`pickup_id` unique). El Pickup sigue inmutable: la recepción es
 * un registro hijo. `received_weight_kg`/`discrepancy_pct`/`received_at`/`received_by_user_id`
 * son nullable hasta reconciliar.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('receptions', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->char('uuid', 36)->unique(); // server-side (HasUuid)

            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            // Una recepción por Pickup: unique en la FK.
            $table->foreignId('pickup_id')->unique()->constrained('pickups');
            $table->foreignId('plant_id')->constrained('plants');
            // Operario que reconcilió (se setea al pesar; null mientras está abierta).
            $table->foreignId('received_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->decimal('declared_weight_kg', 8, 2); // copiado del Pickup al abrir
            $table->decimal('received_weight_kg', 8, 2)->nullable(); // pesado en planta
            $table->decimal('discrepancy_pct', 5, 2)->nullable(); // (recibido-declarado)/declarado*100
            $table->boolean('discrepancy_flagged')->default(false);
            $table->text('discrepancy_notes')->nullable(); // obligatorio si |pct| > 15%

            $table->string('pickup_tag_code'); // etiqueta/TRQ usado para identificar el Pickup
            $table->timestamp('received_at')->nullable(); // null = abierta; sellado = reconciliada

            $table->timestamps();
            $table->softDeletes();

            $table->index('operator_id', 'idx_receptions_operator');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('receptions');
    }
};
