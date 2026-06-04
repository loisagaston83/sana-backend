<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pickup_requests (SANA-3) — solicitud de recolección bajo demanda. Hijo directo del
 * Operator (Gate 1 simple). El Admin la asigna a una Route (assigned_route_id).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_requests', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->char('uuid', 36)->unique();

            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('sucursal_id')->constrained('generator_sucursales');

            $table->enum('urgency', ['normal', 'urgent'])->default('normal');
            $table->string('preferred_window')->nullable();
            $table->text('notes')->nullable();
            $table->enum('status', ['pending', 'assigned', 'cancelled'])->default('pending');
            $table->foreignId('assigned_route_id')->nullable()->constrained('routes')->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['operator_id', 'status'], 'idx_pickup_requests_operator_status');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_requests');
    }
};
