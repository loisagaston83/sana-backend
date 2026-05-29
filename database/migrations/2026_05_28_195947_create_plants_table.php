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
        Schema::create('plants', function (Blueprint $table) {
            // T01-M (tabla #13 del orden FK): primera y única tabla del
            // bounded context "Planta" en SANA-1. La entidad más
            // "vainilla" del proyecto — toda reaplicación de patrones
            // existentes, ningún patrón nuevo a nivel schema.
            //
            // Composición de patrones:
            //  - Gate 1 SIMPLE (operator_id FK directa, paridad con
            //    vehicles/drivers).
            //  - Coordenadas decimal(10,7) NOT NULL REGLA-040 (paridad
            //    con generator_sucursales T01-I).
            //  - active boolean default true (patrón 5.5 variante
            //    boolean, paridad con sucursales y responsibles).
            //  - SoftDeletes propio REGLA-031 (molde generators/
            //    sucursales/vehicles/drivers).
            //
            // SIN enums: solo active boolean. Por lo tanto NO hay tests
            // *_rejects_invalid_value_on_mysql en este pack (a
            // diferencia de vehicles/drivers).
            //
            // SIN documentación regulatoria a nivel schema (no CAA, no
            // habilitación, no vencimientos). Si SANA-5 o futuros
            // bounded contexts exigen capturar habilitación municipal/
            // provincial, se agrega en migración posterior.
            //
            // Plant ES Auditable a nivel modelo desde REGLA-029 (commit
            // e655a7f), que incorporó Plant + GeneratorSucursal +
            // GeneratorResponsible al trait Auditable. No afecta schema;
            // lo notamos acá porque, aun siendo Plant auditable, el sync
            // de plant_residue_type NO queda auditado por reflejo: owen-it
            // no audita el attach/detach de relaciones belongsToMany.
            //
            // Motor/charset explícitos por ADR-0010 (patrón T01).
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            // --- Identidad ---
            $table->id();
            $table->char('uuid', 36)->unique();

            // --- Tenant (Gate 1 simple) ---
            // Paridad con vehicles (T01-K) / drivers (T01-L): cuelga
            // directo del operator, sin cadena transitiva.
            $table->foreignId('operator_id')
                ->constrained('operators')
                ->cascadeOnDelete();

            // --- Identificación ---
            // SIN unique sobre name (decisión de gate humano T01-M Q6):
            // el spec literal solo declara uuid unique. La pregunta
            // "¿unique compuesto (operator_id, name) para bloquear
            // duplicados por operador?" queda abierta al analista, no
            // se implementa proactivamente.
            $table->string('name');

            // --- Dirección física ---
            $table->string('address_street');
            $table->string('address_number');
            $table->string('address_city');
            $table->string('address_province');

            // --- Coordenadas WGS84 (REGLA-040) ---
            // NOT NULL: las plantas requieren ubicación geográfica
            // (validación para asignación a rutas en SANA-3). Paridad
            // exacta con generator_sucursales (T01-I), que también
            // tiene lat/long NOT NULL por la misma regla.
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);

            // --- Estado operativo (patrón 5.5 variante boolean) ---
            // default true: toda planta nueva nace activa. contracts/
            // plants.md L67 confirma: "active boolean (optional, default
            // true)". 'active=false' (pausa operativa) y deleted_at
            // (baja administrativa via SoftDeletes) son ortogonales —
            // misma coexistencia que en sucursales (T01-I).
            $table->boolean('active')->default(true);

            // --- Timestamps + SoftDeletes ---
            // REGLA-031 + H-ADMIN-10: baja requiere "sin recepciones
            // activas" (validación completa en SANA-5; en SANA-1 solo
            // se captura el deleted_at). El canónico documenta que el
            // heredado no marcaba soft delete acá y se agregó por esta
            // regla — ver data-model.md L433-436.
            $table->timestamps();
            $table->softDeletes();

            // --- Índice nombrado ---
            //
            // idx_plants_operator SIMPLE: NECESARIO. A diferencia de
            // T01-J/K/L (donde un unique compuesto con operator_id
            // leftmost hacía redundante el índice simple del FK, por
            // patrón 12), plants NO tiene unique compuesto que cubra
            // operator_id. Es la única fuente de índice para el global
            // scope multi-tenant de BelongsToOperator (filtro principal).
            //
            // Patrón 12 NO aplica acá — el simple es real, no redundante.
            $table->index('operator_id', 'idx_plants_operator');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('plants');
    }
};
