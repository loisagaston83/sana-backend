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
        Schema::create('drivers', function (Blueprint $table) {
            // T01-L (tabla #12 del orden FK): segunda tabla del bounded
            // context "Transporte". Cuelga DIRECTAMENTE del operator
            // (Gate 1 simple, paridad con vehicles) y además se vincula
            // 1:N con users.
            //
            // MODELO B (1:N) — REFORMULACIÓN DE REGLA-037
            //
            // REGLA-037 original (spec.md L376): "Un Chofer está
            // vinculado 1:1 a un usuario con rol Recolector".
            // Implementación previa propuesta: drivers.user_id UNIQUE
            // simple global.
            //
            // Decisión de negocio del analista (gate humano T01-L,
            // modelo B): una persona puede ser conductor de N operadores.
            // Identidad compartida via users global; el "legajo" es por
            // operador. user_id pasa de unique simple a parte del unique
            // compuesto (operator_id, user_id) — 1:1 garantizado DENTRO
            // del operador.
            //
            // Justificación del cambio (NO requiere ADR nuevo):
            //   1. REGLA-037 NO está en ningún ADR (14 ADRs aceptados,
            //      0 menciones). Es regla de spec sin respaldo
            //      arquitectónico — basta reformular en spec/data-model.
            //   2. ADR-0012 (Spatie teams, ACEPTADO) ya permite que un
            //      mismo user tenga roles distintos en operadores
            //      distintos ("Administrativo en Operador A y Recolector
            //      en Operador B"). El user_id unique simple bloqueaba
            //      ese escenario para el rol Recolector. El cambio 1:N
            //      ALINEA el schema con un ADR ya aceptado.
            //
            // Motor/charset explícitos por ADR-0010 (patrón T01).
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            // --- Identidad ---
            $table->id();
            $table->char('uuid', 36)->unique();

            // --- Vínculo persona (1:N global, 1:1 por operador) ---
            //
            // cascadeOnDelete: paridad con operator_user.user_id (T01-F).
            // users tiene SoftDeletes propio Y drivers también →
            // patrón 10 SABOR 2 (padre y hijo ambos con SoftDeletes,
            // mismo que sucursales↔generators en T01-I). El cascade FK
            // solo dispara en forceDelete físico del user (escenario
            // extraordinario tipo GDPR/cleanup); soft delete del user
            // es UPDATE deleted_at y NO toca drivers.
            //
            // SIN unique simple sobre user_id: bajo 1:N el unique global
            // se derogó. El unique vive en el compuesto al final del
            // bloque.
            $table->foreignId('user_id')
                ->constrained('users')
                ->cascadeOnDelete();

            // --- Tenant (Gate 1 simple) ---
            // Paridad con vehicles (T01-K): cuelga directo del operator,
            // sin cadena transitiva. cascadeOnDelete por defensa en
            // profundidad.
            $table->foreignId('operator_id')
                ->constrained('operators')
                ->cascadeOnDelete();

            // --- Datos personales ---
            $table->string('first_name');
            $table->string('last_name');

            // dni SIN unique (Q1 resuelta bajo 1:N): el mismo dni aparece
            // en N filas legítimas — una persona, N operadores. Un
            // unique global es impracticable. La identidad de la persona
            // vive en users; dni acá es dato del legajo, no clave.
            $table->string('dni');

            $table->string('phone')->nullable();

            // --- Licencia de conducir (regulatorio) ---
            $table->string('license_number');
            // license_class: string LIBRE, NO enum. "B1, C, D2, etc."
            // del data-model es ejemplo, no constraint. La validación de
            // categorías válidas vive en T08-C FormRequest si aplica.
            $table->string('license_class');
            // NOT NULL — asimetría regulatoria explícita vs vehicles:
            // caa/insurance/vtv del vehículo son date NULLABLE (se
            // capturan "progresivamente"). La licencia del chofer es
            // obligatoria por regulación (REGLA-038): sin licencia, no
            // hay chofer.
            $table->date('license_expires_at');

            // --- Capacitación en materiales peligrosos (opcional) ---
            $table->string('hazardous_training_cert')->nullable();
            $table->date('hazardous_training_expires_at')->nullable();

            // --- Preferencias operativas ---
            $table->string('preferred_zone')->nullable();
            // weekly_days_off json NOT NULL: PRIMERA columna json NOT
            // NULL del proyecto. Antecedentes nullable: business_hours
            // (T01-I), allowed_states (T01-K). Acá es NOT NULL porque
            // la disponibilidad semanal es input obligatorio del alta
            // (afecta el armado de rutas — validación operativa en
            // SANA-3).
            $table->json('weekly_days_off');

            // --- Estado operativo (patrón 5.5, paridad con vehicles) ---
            // Default 'active' resuelve la ambigüedad del response POST
            // en contracts/fleet.md L323. 'inactive' y deleted_at son
            // ortogonales (inactive = pausa operativa; deleted_at =
            // baja administrativa via SoftDeletes).
            $table->enum('status', ['active', 'on_leave', 'inactive'])
                ->default('active');

            $table->text('notes')->nullable();

            // --- Timestamps + SoftDeletes ---
            // Molde vehicles/generators (REGLA-031).
            $table->timestamps();
            $table->softDeletes();

            // --- Índice unique compuesto (patrón 13) ---
            //
            // PRIMER compuesto del proyecto con AMBAS columnas FK
            // (operator_id→operators, user_id→users). Garantiza la
            // semántica 1:N del modelo B: el mismo user puede ser driver
            // en N operadores distintos, pero NO dos veces en el mismo
            // operador.
            //
            // Orden (operator_id, user_id) DELIBERADO:
            //   1) operator_id leftmost-prefix cubre el global scope
            //      multi-tenant de BelongsToOperator (filtro principal).
            //   2) Satisface el índice del FK operator_id en MySQL — no
            //      hace falta crear idx_drivers_operator simple aparte.
            //   3) El FK user_id NO es leftmost — MySQL le crea su
            //      propio índice automáticamente para satisfacer la
            //      constraint FK; SQLite no lo necesita para FK
            //      enforcement.
            $table->unique(['operator_id', 'user_id'], 'idx_drivers_operator_user');

            // NOTAS sobre índices OMITIDOS:
            //
            //   - idx_drivers_user simple (user_id): NO se crea. El 1:1
            //     global de la REGLA-037 original (que justificaba este
            //     unique simple) se derogó bajo el modelo B. El query
            //     "todos los drivers de un user" (potencial caso de uso
            //     "qué operadores tiene este chofer") usaría el índice
            //     auto-creado del FK user_id en MySQL.
            //
            //   - idx_drivers_operator simple (operator_id): NO se crea.
            //     Cubierto por leftmost-prefix del compuesto. Patrón 12
            //     (divergencia deliberada vs tasks.md L231 + data-model
            //     §11 L558). Mismo trato que idx_responsibles_sucursal
            //     (T01-J) e idx_vehicles_operator (T01-K).
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('drivers');
    }
};
