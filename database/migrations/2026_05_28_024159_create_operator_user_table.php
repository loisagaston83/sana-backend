<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('operator_user', function (Blueprint $table) {
            // T01-F: tabla de membresía operator↔user con metadata.
            // NO es pivot puro: tiene id propio, joined_at, status y timestamps.
            // Permite expandir metadata sin migration breaking.
            //
            // Ambas FKs con cascadeOnDelete:
            //   - operator_id → operators: operators NO tiene SoftDeletes
            //     (data-model §1). Solo se borra físicamente; el cascade
            //     evita memberships huérfanas.
            //   - user_id → users: users SÍ tiene SoftDeletes. El cascade
            //     solo se dispara en hard delete (GDPR / forceDelete). En
            //     operación normal (soft delete) la membresía persiste —
            //     comportamiento deseado.
            //
            // Unique compuesto con nombre explícito 'idx_operator_user'
            // (textual de tasks.md). Garantiza que un mismo user no puede
            // ser miembro del mismo operator dos veces.
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('operator_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->timestamp('joined_at');
            $table->enum('status', ['active', 'revoked'])->default('active');
            $table->timestamps();

            $table->unique(['operator_id', 'user_id'], 'idx_operator_user');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operator_user');
    }
};
