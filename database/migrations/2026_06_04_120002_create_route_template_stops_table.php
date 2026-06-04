<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * route_template_stops (SANA-3) — parada de una plantilla. Entidad TRANSITIVA:
 * cuelga del template (FK template_id). operator_id DENORMALIZADO (Gate 1) para
 * que el global scope filtre sin JOIN; lo hereda del template (N4-padre, ADR-0016).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('route_template_stops', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->char('uuid', 36)->unique();

            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('template_id')->constrained('route_templates')->cascadeOnDelete();
            $table->foreignId('sucursal_id')->constrained('generator_sucursales');

            $table->unsignedTinyInteger('sequence_order');
            $table->unsignedSmallInteger('estimated_duration_min')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['template_id', 'sequence_order'], 'uq_route_template_stops_order');
            $table->index('operator_id', 'idx_route_template_stops_operator');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_template_stops');
    }
};
