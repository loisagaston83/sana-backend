<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pickup_code_sequences (SANA-4) — correlativo del código de troquel (TRQ), por
 * operador y fecha. El job de troquel hace `lockForUpdate` sobre la fila antes de
 * incrementar `last_sequence`, garantizando que dos jobs concurrentes no asignen el
 * mismo TRQ. Infra: PK compuesta (operator_id, date), sin id ni timestamps.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_code_sequences', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->date('date');
            $table->unsignedInteger('last_sequence')->default(0);

            $table->primary(['operator_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_code_sequences');
    }
};
