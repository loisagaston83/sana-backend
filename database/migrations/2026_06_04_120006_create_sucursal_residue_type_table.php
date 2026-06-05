<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * sucursal_residue_type (SANA-4 / P60 → S36) — pivote PURO M:N entre
 * generator_sucursales y residue_types: los "tipos de residuo esperados" de una
 * parada son atributo de la SUCURSAL (no del contrato). Lo consume F1
 * (GET /me/route-today → expected_residue_types) y la guarda de compatibilidad.
 *
 * Mismo patrón que vehicle_residue_type / plant_residue_type (patrones 14 + 15):
 *  - PK compuesta (sucursal_id, residue_type_id); sin id, sin timestamps, sin
 *    operator_id (el tenant se resuelve transitivamente vía generator_sucursales).
 *  - Pata dominio (sucursal_id) → cascadeOnDelete; pata catálogo (residue_type_id)
 *    → restrictOnDelete (el catálogo global no se borra estando en uso).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sucursal_residue_type', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            // Pata DOMINIO: el pivote no tiene sentido sin la sucursal. La sucursal
            // tiene SoftDeletes propio → el cascade FK solo dispara en forceDelete.
            $table->foreignId('sucursal_id')
                ->constrained('generator_sucursales')
                ->cascadeOnDelete();

            // Pata CATÁLOGO (patrón 15): residue_types es global sin SoftDeletes;
            // su baja real es active=false, no DELETE. restrictOnDelete fuerza la
            // limpieza explícita previa del pivote.
            $table->foreignId('residue_type_id')
                ->constrained('residue_types')
                ->restrictOnDelete();

            // PK compuesta (patrón 14): sucursal_id leftmost cubre el índice del FK;
            // residue_type_id obtiene su índice automático para el enforcement de FK.
            $table->primary(['sucursal_id', 'residue_type_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sucursal_residue_type');
    }
};
