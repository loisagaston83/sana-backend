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
        Schema::create('generator_sucursales', function (Blueprint $table) {
            // T01-I: primera tabla hija de generators. Primer hijo con
            // SoftDeletes propio. Primera materialización del Gate 1
            // (denormalización de operator_id).
            // Motor/charset explícitos por ADR-0010 (patrón T01).
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            // --- Identidad ---
            $table->id();
            $table->char('uuid', 36)->unique();

            // --- Padre directo ---
            // cascadeOnDelete: padre (generators) tiene SoftDeletes propio,
            // por lo que el cascade solo se dispara en forceDelete del
            // generator (escenario extraordinario: GDPR/cleanup). El soft
            // delete operativo del generator es UPDATE de deleted_at y NO
            // toca esta tabla — la sucursal queda intacta y visible vía
            // withTrashed() desde el modelo padre.
            $table->foreignId('generator_id')
                ->constrained('generators')
                ->cascadeOnDelete();

            // --- Multi-tenant denormalizado [Gate 1] ---
            // operator_id duplica generator.operator_id para que el global
            // scope de BelongsToOperator filtre sin JOIN. La invariante
            // operator_id == generator.operator_id la garantiza el trait
            // BelongsToOperator (T03), seteándolo en `creating` desde
            // $this->generator->operator_id. NO hay enforcement de schema:
            // CHECK cross-table no es soportado por MySQL (los CHECK no
            // permiten subqueries) y un trigger DB introduce drift entre
            // SQLite y MySQL en testing.
            //
            // cascadeOnDelete como defensa en profundidad: si por algún
            // bug aplicación queda una sucursal con operator_id stale, el
            // cascade la limpia igual cuando se hard-deletea el operator.
            // El cascade vía generator_id ya cubriría el caso normal; este
            // garantiza idempotencia respecto al orden de evaluación de FKs.
            $table->foreignId('operator_id')
                ->constrained('operators')
                ->cascadeOnDelete();

            // --- Identificación ---
            $table->string('alias'); // "Sede Central", "Anexo Florida"

            // --- Dirección física ---
            $table->string('address_street');
            $table->string('address_number');
            $table->string('address_apartment')->nullable();
            $table->string('address_city');
            $table->string('address_province');
            $table->string('address_postal_code');

            // --- Coordenadas WGS84 (REGLA-040) ---
            $table->decimal('latitude', 10, 7);
            $table->decimal('longitude', 10, 7);

            // --- Contacto ---
            $table->string('phone')->nullable();
            $table->string('contact_email')->nullable();

            // --- Operativa de pickup ---
            // Primera columna json del proyecto. MySQL la materializa como
            // tipo JSON nativo; SQLite la guarda como TEXT. El cast a array
            // vive en el modelo (T03) con $casts = ['business_hours' =>
            // 'array']. No hay test cross-driver del tipo exacto — la
            // existencia de la columna alcanza.
            $table->json('business_hours')->nullable();
            $table->string('pickup_window')->nullable(); // "8-12"
            $table->text('special_instructions')->nullable();

            // --- Jurisdicción regulatoria (enum sin default, NOT NULL) ---
            $table->enum('jurisdiction', ['nacional', 'baires_provincia', 'caba', 'larioja', 'otro']);

            // --- Estado operativo ---
            // boolean, no enum: a diferencia de generators.status (4 valores),
            // sucursales solo tiene activa/inactiva. Default true porque
            // toda sucursal nueva nace activa.
            $table->boolean('active')->default(true);

            // --- Timestamps + soft delete ---
            $table->timestamps();
            // SoftDeletes propio (REGLA-031). Asimetría con padre confirmada
            // por patrón 10 V14.
            $table->softDeletes();

            // --- Índices nombrados ---
            // idx_sucursales_operator: tasks L193 + data-model §11 L554.
            // Crítico para el global scope multi-tenant (filtro principal).
            $table->index('operator_id', 'idx_sucursales_operator');
            // idx_sucursales_generator: NO está en tasks.md L193 (T01-I)
            // pero SÍ aparece el equivalente en T01-J (idx_responsibles_sucursal).
            // Lo agregamos por:
            //   1) Paridad SQLite/MySQL: SQLite no auto-indexa FKs.
            //   2) Query crítico: "listar sucursales del generator X" es
            //      operación frecuente (detalle de generator, validación
            //      REGLA-035, armado de pickup orders).
            //   3) Asimetría tasks.md vs T01-J es probablemente omisión
            //      del redactor. Anotado como deuda documental.
            $table->index('generator_id', 'idx_sucursales_generator');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('generator_sucursales');
    }
};
