<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * route_templates (SANA-3) — plantilla recurrente de ruta. Hijo directo del
 * Operator (Gate 1 simple). Materializa Routes vía routes:materialize (ADR-0024).
 * recurrence es json (solo {freq:weekly, days_of_week:[...]} en el MVP, S35).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('route_templates', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->char('uuid', 36)->unique();

            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('plant_id')->constrained('plants');

            $table->string('name');
            $table->json('recurrence');
            $table->boolean('active')->default(true);

            $table->timestamps();
            $table->softDeletes();

            $table->index('operator_id', 'idx_route_templates_operator');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_templates');
    }
};
