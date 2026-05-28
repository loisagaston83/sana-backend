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
        Schema::create('user_activation_tokens', function (Blueprint $table) {
            // T01-D: tokens de activación con FK física a users.
            // NO lleva operator_id (cuelga de un user global). Solo `created_at`
            // (sin updated_at) por convención de tabla de tokens.
            //
            // cascadeOnDelete: si el user se borra FÍSICAMENTE (hard delete:
            // data cleanup, GDPR, forceDelete en tests), los tokens se van
            // con él. En operación normal users usa SoftDeletes y el cascade
            // NO se dispara — "borrar un user" es un UPDATE de deleted_at.
            //
            // El foreignId()->constrained() crea automáticamente el índice
            // sobre user_id, que cubre el `idx_activation_tokens_user` de tasks.md.
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('user_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('token')->unique();
            $table->timestamp('expires_at');
            $table->timestamp('used_at')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_activation_tokens');
    }
};
