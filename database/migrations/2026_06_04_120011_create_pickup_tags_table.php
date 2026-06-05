<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pickup_tags (SANA-4) — etiqueta/QR del talonario pre-impreso. NO offline: se
 * siembra/gestiona online y el chofer la descarga al iniciar turno. Hijo directo del
 * Operator (operator_id). Ciclo: issued → assigned → used → lost. `code` es la
 * identidad del QR (no lleva uuid). pickup_id se setea al usarse.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_tags', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->string('code')->unique(); // "OP-001-0123"

            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('assigned_to_driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->timestamp('assigned_at')->nullable();
            $table->foreignId('pickup_id')->nullable()->constrained('pickups')->nullOnDelete();
            $table->timestamp('used_at')->nullable();

            $table->enum('status', ['issued', 'assigned', 'used', 'lost'])->default('issued');

            $table->timestamps();

            $table->index(['operator_id', 'assigned_to_driver_id'], 'idx_pickup_tags_operator_driver');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_tags');
    }
};
