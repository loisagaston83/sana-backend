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
        Schema::create('vehicles', function (Blueprint $table) {
            // T01-K (tabla #10 del orden FK): primera tabla del bounded
            // context "Transporte". Cuelga DIRECTAMENTE del operator —
            // Gate 1 simple, no transitivo. Sin invariantes cross-tabla.
            //
            // Novedades respecto a T01-H/I/J:
            //  1. Primera tabla con DOS enums simultáneos: vehicle_type
            //     (sin default, patrón 8) y status (con default 'active',
            //     patrón 5.5).
            //  2. Primera columna json nullable (allowed_states).
            //     Antecedente previo: generator_sucursales.business_hours
            //     (T01-I), también nullable.
            //
            // Motor/charset explícitos por ADR-0010 (patrón T01, paridad
            // con T01-H/I/J).
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            // --- Identidad ---
            $table->id();
            $table->char('uuid', 36)->unique();

            // --- Tenant (Gate 1 simple) ---
            // cascadeOnDelete: hard delete del operator (escenario
            // extraordinario tipo GDPR/cleanup) limpia los vehicles del
            // operator. Paridad con T01-H (generators) y T01-I/J
            // (denormalizado). NO hay cadena transitiva acá — vehicle
            // cuelga directo, así que tampoco hay invariante cross-tabla
            // que sostener.
            $table->foreignId('operator_id')
                ->constrained('operators')
                ->cascadeOnDelete();

            // --- Identificación del vehículo ---
            $table->string('plate');
            $table->string('brand');
            $table->string('model');
            $table->smallInteger('year');

            // --- Tipo (patrón 8: enum sin default) ---
            // El tipo de vehículo es propiedad intrínseca — no hay valor
            // inicial razonable. Insert obligatorio. En MySQL el SET
            // rechaza valores fuera del enum; en SQLite el affinity TEXT
            // no enforza el set (sí el NOT NULL).
            $table->enum('vehicle_type', ['pickup', 'truck_small', 'truck_medium', 'truck_large']);

            // --- Capacidad y compatibilidades ---
            $table->decimal('max_capacity_kg', 8, 2);

            // allowed_states json nullable: tasks.md L209 lo pide
            // explícito; data-model.md L362 no califica pero el contract
            // POST (contracts/fleet.md L71) lo marca optional. Conservador:
            // nullable. El set efectivo de valores (['solid','liquid'] vs
            // ['solid','liquid','both']) NO se enforza a nivel DB — es
            // json libre. La validación vive en T08-C CreateVehicleRequest.
            $table->json('allowed_states')->nullable();

            // --- Documentación regulatoria (todos nullable) ---
            // Vencimientos se CAPTURAN en SANA-1; la validación de
            // no-asignación a Route (REGLA-039, CAA-bloqueo) vive en
            // SANA-3, fuera de scope acá.
            $table->string('caa_number')->nullable();
            $table->date('caa_expires_at')->nullable();
            $table->date('insurance_expires_at')->nullable();
            $table->date('vtv_expires_at')->nullable();

            // --- Estado operativo (patrón 5.5: enum con default) ---
            // Default 'active' resuelve la ambigüedad del response POST
            // en contracts/fleet.md L91 (que muestra status:"active" sin
            // que el create lo envíe). Default vive en columna, no en
            // el Service. 'retired' y deleted_at son ortogonales:
            //   - 'retired' = retiro operativo (vehículo conservado en
            //      BD para histórico, sin asignación a Routes).
            //   - deleted_at = baja administrativa via SoftDeletes.
            $table->enum('status', ['active', 'in_maintenance', 'retired'])
                ->default('active');

            $table->text('notes')->nullable();

            // --- Timestamps + SoftDeletes ---
            // Molde generators/sucursales (REGLA-031), no responsibles.
            $table->timestamps();
            $table->softDeletes();

            // --- Índices ---
            //
            // Patrón 13: unique compuesto scopeado por operator. NO global
            // (a diferencia de cuit en operators/generators). Una misma
            // patente puede existir legítimamente en operadores distintos
            // (vehículo transferido entre operadores, por ejemplo).
            //
            // Orden (operator_id, plate) DELIBERADO:
            //   1) operator_id como leftmost-prefix cubre el global scope
            //      multi-tenant (filtro principal de BelongsToOperator).
            //   2) Satisface el índice del FK operator_id en MySQL — no
            //      hace falta crear idx_vehicles_operator simple aparte.
            //   3) Permite queries "patente X dentro del operador Y" con
            //      lookup directo por el unique compuesto.
            //
            // tasks.md L216 + data-model.md L557 piden idx_vehicles_
            // operator simple por separado, pero es redundante: el
            // compuesto ya lo cubre por leftmost-prefix. Divergencia
            // deliberada documentada por patrón 12 (omisión del redactor
            // de tasks.md, no cambio de scope). Mismo trato que con
            // idx_responsibles_sucursal en T01-J.
            $table->unique(['operator_id', 'plate'], 'idx_vehicles_operator_plate');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('vehicles');
    }
};
