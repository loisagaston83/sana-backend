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
        Schema::create('vehicle_residue_type', function (Blueprint $table) {
            // T01-K (tabla #11 del orden FK): PRIMER PIVOT PURO del
            // proyecto. Hasta acá el único pivot con migración propia era
            // operator_user (T01-F), pero NO es puro — tiene id,
            // joined_at, status, timestamps. Aquel es pivot enriquecido;
            // este es pivot mínimo. Sin antecedente directo.
            //
            // Patrones nuevos consolidados acá (aprobados en gate humano):
            //
            //   Patrón 14 — Pivot puro M:N con PK compuesta:
            //     Sin surrogate id. Sin timestamps. Sin operator_id
            //     denormalizado. Solo las dos FK + PK compuesta.
            //
            //   Patrón 15 — FK hacia catálogo global protegida con
            //     restrictOnDelete (residue_type_id, ver más abajo).
            //
            // Motor/charset explícitos por ADR-0010 (patrón T01).
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            // --- Pata DOMINIO (patrón 10 sabor 3 reaplicado) ---
            // cascadeOnDelete: el pivot no tiene sentido sin el vehicle.
            // vehicle tiene SoftDeletes propio → el cascade FK solo
            // dispara en forceDelete físico (escenario extraordinario).
            // Soft delete del vehicle = UPDATE deleted_at, NO dispara
            // cascade — el pivot queda intacto. Comportamiento deseado:
            // si se reactiva el vehicle, sus capacidades siguen ahí.
            $table->foreignId('vehicle_id')
                ->constrained('vehicles')
                ->cascadeOnDelete();

            // --- Pata CATÁLOGO (patrón 15 — restrictOnDelete) ---
            // residue_types es catálogo GLOBAL compartido entre operadores
            // (T01-A: sin operator_id, sin SoftDeletes). La baja real del
            // catálogo es active=false, NO DELETE — los registros del
            // catálogo no se borran en operación normal.
            //
            // Por qué restrictOnDelete y no cascade:
            //   - cascadeOnDelete: borrar accidentalmente un tipo en uso
            //     (operación admin DB directa, por ejemplo) limpiaría
            //     capacidades de vehículos en silencio, sin auditoría.
            //     Pérdida de datos irrecuperable.
            //   - restrictOnDelete: el DELETE del catálogo en uso falla
            //     con FK violation. Forza limpieza explícita previa del
            //     pivot. Protege el catálogo y deja rastro del intento
            //     en logs DB.
            //
            // Por qué no nullOnDelete:
            //   - residue_type_id es parte de la PK compuesta. No puede
            //     ser null. nullOnDelete generaría error de schema.
            //
            // Decisión Q7.b firmada en gate humano T01-K.
            $table->foreignId('residue_type_id')
                ->constrained('residue_types')
                ->restrictOnDelete();

            // --- PK compuesta (patrón 14) ---
            //
            // Orden (vehicle_id, residue_type_id) deliberado:
            //   1) vehicle_id como leftmost-prefix cubre el índice del FK
            //      vehicle_id (MySQL no auto-crea índice redundante).
            //   2) Queries críticas del modelo (Vehicle::residueTypes()
            //      via BelongsToMany) filtran primero por vehicle_id.
            //   3) El FK residue_type_id NO es leftmost — MySQL le crea
            //      su propio índice automáticamente; SQLite no lo
            //      necesita para FK enforcement.
            //
            // Spec: data-model.md L383 + tasks.md L219 (ambas dicen
            // "PK (vehicle_id, residue_type_id)"). Sin ambigüedad.
            //
            // NO declarar index manual para residue_type_id — el FK ya
            // garantiza enforcement, y MySQL auto-crea el índice para
            // satisfacer la constraint. En SQLite el lookup por
            // residue_type_id es full-scan, pero el caso de uso
            // ("vehicles que transportan tipo X") no es crítico en
            // SANA-1 (no aparece en contracts/fleet.md).
            $table->primary(['vehicle_id', 'residue_type_id']);

            // No timestamps (Q8 firmada): auditoría del sync vive en la
            // tabla `audits` vía Auditable en Vehicle (T03-I), no en
            // columnas propias del pivot.
            //
            // No operator_id (Q6 firmada): residue_types es global;
            // vehicle_id ya resuelve el tenant transitivamente vía
            // vehicles.operator_id. El pivot solo se recorre via
            // Vehicle::residueTypes(), ya scopeado por BelongsToOperator.
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vehicle_residue_type');
    }
};
