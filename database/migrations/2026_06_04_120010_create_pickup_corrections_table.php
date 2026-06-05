<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pickup_corrections (SANA-4 / F4) — corrección post-firma de un Pickup inmutable,
 * con aprobación de un Administrativo distinto del que la registró (segregación de
 * funciones: approved_by_user_id != requested_by_user_id, regla en el service).
 * El original no cambia; la corrección genera un PDF hijo encadenado.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_corrections', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->char('uuid', 36)->unique();

            $table->foreignId('pickup_id')->constrained('pickups')->cascadeOnDelete();

            $table->string('field_corrected'); // "bag_count" | "declared_weight_kg"
            $table->string('old_value');
            $table->string('new_value');
            $table->text('reason');

            $table->foreignId('requested_by_user_id')->constrained('users');
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users');

            $table->enum('status', ['pending', 'approved', 'rejected'])->default('pending');
            $table->timestamp('approved_at')->nullable();
            $table->string('pdf_url')->nullable();

            $table->timestamps();

            $table->index('pickup_id', 'idx_pickup_corrections_pickup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_corrections');
    }
};
