<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * routes (SANA-3) — hoja de ruta concreta de un día. Máquina de estados ADR-0023
 * (status NO se setea por asignación masiva; sólo por métodos de transición).
 *
 * idx(operator_id, scheduled_at): listado del día (filtro principal). unique(template_id,
 * scheduled_at): idempotencia de materialización (ADR-0024) — MySQL/SQLite permiten
 * múltiples NULL en template_id, así que las rutas ad-hoc no chocan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('routes', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->char('uuid', 36)->unique();

            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('plant_id')->constrained('plants');
            $table->foreignId('template_id')->nullable()->constrained('route_templates')->nullOnDelete();
            $table->foreignId('driver_id')->nullable()->constrained('drivers')->nullOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained('vehicles')->nullOnDelete();

            $table->date('scheduled_at');
            $table->enum('status', ['draft', 'published', 'in_progress', 'completed', 'closed'])->default('draft');

            $table->timestamp('published_at')->nullable();
            $table->timestamp('started_at')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('closed_at')->nullable();

            $table->text('notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['operator_id', 'scheduled_at'], 'idx_routes_operator_date');
            $table->unique(['template_id', 'scheduled_at'], 'uq_routes_template_date');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('routes');
    }
};
