<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * route_stops (SANA-3) — parada de la Route concreta (congelada al materializar o
 * creada ad-hoc). Entidad TRANSITIVA: cuelga de la route (FK route_id). operator_id
 * denormalizado, heredado de la route (N4-padre, ADR-0016). Es lo que consume la PWA
 * del Recolector en SANA-4.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('route_stops', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->char('uuid', 36)->unique();

            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('route_id')->constrained('routes')->cascadeOnDelete();
            $table->foreignId('sucursal_id')->constrained('generator_sucursales');

            $table->unsignedTinyInteger('sequence_order');
            $table->unsignedSmallInteger('estimated_duration_min')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->unique(['route_id', 'sequence_order'], 'uq_route_stops_order');
            $table->index('operator_id', 'idx_route_stops_operator');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('route_stops');
    }
};
