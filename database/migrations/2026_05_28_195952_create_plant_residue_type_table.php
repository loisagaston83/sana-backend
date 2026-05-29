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
        Schema::create('plant_residue_type', function (Blueprint $table) {
            // T01-M (tabla #14 del orden FK): ESPEJO EXACTO de
            // vehicle_residue_type (T01-K). El spec lo declara
            // explícito en data-model.md L446: "Espejo de
            // `vehicle_residue_type`". Sin variaciones — mismas
            // decisiones, mismos patrones, mismo cascade asimétrico.
            //
            // Reaplicación directa de patrones consolidados:
            //
            //   Patrón 14 — Pivot puro M:N con PK compuesta:
            //     Sin surrogate id. Sin timestamps. Sin operator_id
            //     denormalizado. Solo las dos FK + PK compuesta.
            //
            //   Patrón 15 — FK hacia catálogo global con
            //     restrictOnDelete (residue_type_id, ver más abajo).
            //
            //   Patrón 10 sabor 3 — Padre (plants) con SoftDeletes /
            //     pivot sin SoftDeletes. Soft delete del plant es
            //     UPDATE deleted_at, NO dispara cascade — el pivot
            //     queda intacto. Comportamiento deseado: si se
            //     reactiva la plant, sus capacidades siguen ahí.
            //
            // Decisiones por paridad estricta con vehicle_residue_type
            // (firmadas en gate humano T01-M Q9/Q10):
            //  - plant_id cascadeOnDelete (pata dominio).
            //  - residue_type_id restrictOnDelete (pata catálogo).
            //  - SIN operator_id: plant_id ya scopea por tenant
            //    transitivamente vía plants.operator_id.
            //  - SIN timestamps. Nota: Plant ES Auditable a nivel
            //    modelo desde REGLA-029 (commit e655a7f), pero el sync
            //    de este pivot NO queda auditado por reflejo: owen-it no
            //    audita el attach/detach de belongsToMany. Decisión
            //    aceptada (gate Q10): respetar spec literal, NO agregar
            //    timestamps por compensar la falta de auditoría del
            //    pivot — eso sería decisión separada y debería
            //    aplicarse también a vehicle_residue_type para
            //    mantener paridad.
            //
            // Motor/charset explícitos por ADR-0010 (patrón T01).
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            // --- Pata DOMINIO (patrón 10 sabor 3) ---
            // cascadeOnDelete: el pivot no tiene sentido sin la plant.
            // plant tiene SoftDeletes propio → cascade FK solo dispara
            // en forceDelete físico (escenario extraordinario tipo
            // GDPR/cleanup). Soft delete del plant = UPDATE deleted_at,
            // NO dispara cascade — el pivot queda intacto.
            $table->foreignId('plant_id')
                ->constrained('plants')
                ->cascadeOnDelete();

            // --- Pata CATÁLOGO (patrón 15 — restrictOnDelete) ---
            // residue_types es catálogo GLOBAL compartido entre
            // operadores (T01-A: sin operator_id, sin SoftDeletes). La
            // baja real del catálogo es active=false, NO DELETE.
            //
            // Por qué restrictOnDelete y no cascade: cascadeOnDelete
            // limpiaría capacidades de plantas en silencio sin
            // auditoría si alguien borra accidentalmente un tipo en
            // uso (operación admin DB, por ejemplo). restrictOnDelete
            // fuerza limpieza explícita previa del pivot y deja rastro
            // del intento en logs DB.
            //
            // Por qué no nullOnDelete: residue_type_id es parte de la
            // PK compuesta. No puede ser null.
            //
            // Decisión Q9.b firmada por paridad estricta con
            // vehicle_residue_type (T01-K).
            $table->foreignId('residue_type_id')
                ->constrained('residue_types')
                ->restrictOnDelete();

            // --- PK compuesta (patrón 14) ---
            //
            // Orden (plant_id, residue_type_id) per spec data-model.md
            // L445. plant_id como leftmost-prefix cubre el índice del
            // FK plant_id (MySQL no auto-crea índice redundante). El
            // FK residue_type_id NO es leftmost — MySQL le crea su
            // propio índice automáticamente para satisfacer la
            // constraint FK; SQLite no lo necesita para FK enforcement.
            $table->primary(['plant_id', 'residue_type_id']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plant_residue_type');
    }
};
