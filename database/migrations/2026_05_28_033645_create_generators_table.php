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
        Schema::create('generators', function (Blueprint $table) {
            // T01-H: primera tabla de dominio puro post-Spatie.
            // Motor/charset explícitos por regla del header de T01 (patrón
            // operators.php); SQLite los ignora.
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            // --- Identidad ---
            $table->id();
            $table->char('uuid', 36)->unique();

            // --- Multi-tenant ---
            // cascadeOnDelete: operators no tiene SoftDeletes, hard delete
            // del operator solo ocurre en escenarios extraordinarios
            // (GDPR / cleanup). Cuando ocurre, querés limpiar el tenant
            // entero. El SoftDeletes propio de generators protege el flujo
            // operativo normal — un soft delete de generator NO toca al
            // operator (asimetría intencional).
            $table->foreignId('operator_id')
                ->constrained('operators')
                ->cascadeOnDelete();

            // --- Datos principales ---
            $table->string('business_name');
            $table->string('cuit');

            // --- Clasificación (enums sin default, NOT NULL) ---
            $table->enum('category', ['hospital', 'clinic', 'lab', 'office', 'pharmacy', 'vet', 'other']);
            $table->enum('size', ['large', 'medium', 'small']);
            $table->enum('sector', ['public', 'private']);

            // --- Habilitaciones nullable ---
            $table->string('opds_registration')->nullable();
            $table->string('municipal_license')->nullable();
            $table->string('sisa_code')->nullable();

            // --- CAA Generator (ADR-0013, régimen 2 — Generator) ---
            // caa_issued_at es exclusivo de generators (operators no lo
            // tiene). Habilita firma de troqueles del Generador.
            $table->string('caa_number')->nullable();
            $table->date('caa_issued_at')->nullable();
            $table->date('caa_expires_at')->nullable();

            // --- Status + auditoría de estado ---
            // Default 'prospect': H-ADMIN-05 crea el Generador en prospect;
            // la transición a 'active' la valida GeneratorService según
            // REGLA-035 (≥1 responsible.active + CAA Generator vigente).
            $table->enum('status', ['prospect', 'active', 'suspended', 'inactive'])
                ->default('prospect');
            $table->timestamp('status_changed_at')->nullable();
            $table->text('status_reason')->nullable();

            // --- Notas libres ---
            $table->text('notes')->nullable();

            // --- Timestamps + soft delete ---
            $table->timestamps();
            // Primer SoftDeletes en tabla raíz de dominio. Política
            // REGLA-031/REGLA-032: baja lógica; la validación de "no eliminar
            // con Pickups recientes" la hace SANA-4 (Service-level).
            $table->softDeletes();

            // --- Índices nombrados ---
            // cuit unique a nivel sistema (H-ADMIN-05): un CUIT pertenece a
            // una sola entidad jurídica. NO se scopea por operator_id.
            $table->unique('cuit', 'idx_generators_cuit');
            // Index no-unique sobre operator_id para queries multi-tenant.
            // foreignId().constrained() crea un índice implícito; este
            // explícito alinea con el nombre que pide tasks.md L181.
            $table->index('operator_id', 'idx_generators_operator');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('generators');
    }
};
