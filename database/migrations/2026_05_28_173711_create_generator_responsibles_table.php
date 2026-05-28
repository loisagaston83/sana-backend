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
        Schema::create('generator_responsibles', function (Blueprint $table) {
            // T01-J: primera tabla SANA-1 SIN SoftDeletes. La baja lógica
            // vive en la columna `active`. Fuentes materiales de la
            // decisión (el label informal "GAP-2" usado en tasks.md no
            // tiene definición canónica trazable — deuda documental
            // conocida):
            //   - data-model.md §4 L337: "active boolean default true |
            //     desactivar ≠ borrar (no invalida troqueles firmados)".
            //   - contracts/generators.md L570-572: "Soft delete no
            //     aplicado en generator_responsibles ... La baja lógica
            //     es vía active = false. DELETE físico permitido solo
            //     si no tiene troqueles firmados (validación completa
            //     en SANA-4)".
            //
            // Motor/charset explícitos por ADR-0010 (patrón T01,
            // paridad con T01-I).
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            // --- Identidad ---
            $table->id();
            $table->char('uuid', 36)->unique();

            // --- Padre directo (Sucursal) ---
            // cascadeOnDelete: el escenario REAL esperado es soft delete
            // del padre (UPDATE deleted_at), que NO dispara cascade.
            // El cascade físico solo aplica en forceDelete extraordinario
            // del padre (GDPR/cleanup). La protección de "no invalidar
            // troqueles firmados" NO vive en este FK sino en el futuro
            // pickups.responsible_id (SANA-4), que deberá ser
            // restrict/nullOnDelete.
            //
            // Patrón 10 sabor 3 (nuevo en T01-J): padre con SoftDeletes /
            // hijo sin SoftDeletes. Asimetría confirmada por gate humano.
            $table->foreignId('sucursal_id')
                ->constrained('generator_sucursales')
                ->cascadeOnDelete();

            // --- Multi-tenant denormalizado [Gate 1] ---
            // operator_id duplica sucursal.operator_id para que el
            // global scope de BelongsToOperator filtre sin JOIN. La
            // invariante operator_id == sucursal.operator_id la
            // garantiza el trait BelongsToOperator (T03), seteándolo en
            // `creating` desde $this->sucursal->operator_id. NO hay
            // enforcement de schema: CHECK cross-table no es soportado
            // por MySQL (los CHECK no permiten subqueries) y un trigger
            // DB introduce drift entre SQLite y MySQL en testing.
            //
            // cascadeOnDelete como defensa en profundidad (patrón 11,
            // paridad con T01-I): si por algún bug aplicación queda un
            // responsible con operator_id stale, el cascade lo limpia
            // cuando se hard-deletea el operator. El cascade vía
            // sucursal_id → sucursal.operator_id cubriría el caso
            // normal; este garantiza idempotencia respecto al orden de
            // evaluación de FKs.
            $table->foreignId('operator_id')
                ->constrained('operators')
                ->cascadeOnDelete();

            // --- Datos de la persona ---
            $table->string('name');
            $table->string('dni');

            // --- Datos opcionales ---
            $table->string('role')->nullable();     // "Jefe de Residuos", etc.
            $table->string('phone')->nullable();
            $table->string('email')->nullable();    // sin validación email a nivel DB; vive en FormRequest

            // --- Estado operativo (baja lógica) ---
            // boolean default true: toda alta nace activa. Desactivar
            // setea active=false sin borrar la fila (los troqueles
            // firmados quedan vivos, ver fuentes arriba). El endpoint
            // DELETE físico verifica ausencia de relaciones activas
            // conocidas en SANA-1; la validación completa contra
            // pickups vive en SANA-4.
            $table->boolean('active')->default(true);

            // --- Timestamps SIN softDeletes() ---
            // Intencional: sin deleted_at. La baja es por active=false.
            // Ver fuentes en el encabezado de up().
            $table->timestamps();

            // --- Índices nombrados ---
            //
            // Patrón 13 (nuevo en T01-J): unique compuesto scopeado por
            // padre. Aprobado en gate humano T01-J Q1.
            //   - Una persona NO se carga dos veces en la misma sucursal.
            //   - Una persona SÍ puede estar en sucursales distintas
            //     (del mismo operador o de operadores distintos).
            //
            // ORDEN OBLIGATORIO (sucursal_id, dni): sucursal_id como
            // leftmost-prefix cubre dos cosas a la vez:
            //   1) Queries por sucursal (listar responsibles de una
            //      sucursal) usan el índice por prefix.
            //   2) Satisface el índice del FK sucursal_id en MySQL: el
            //      compuesto sirve como índice de FK, así MySQL no
            //      auto-crea uno redundante.
            // NO invertir el orden. Si fuera (dni, sucursal_id), MySQL
            // crearía índice extra sobre sucursal_id para la FK.
            $table->unique(['sucursal_id', 'dni'], 'idx_responsibles_sucursal_dni');

            // idx_responsibles_operator: tasks.md L203 + data-model §11
            // L555. Crítico para el global scope multi-tenant (filtro
            // principal de BelongsToOperator).
            $table->index('operator_id', 'idx_responsibles_operator');

            // NOTA: NO se crea idx_responsibles_sucursal simple.
            //
            // tasks.md L203 lo pide ("idx_responsibles_sucursal") pero
            // el patrón 12 (divergencia deliberada) lo declara
            // redundante: el compuesto idx_responsibles_sucursal_dni
            // ya cubre por leftmost-prefix cualquier query que filtre
            // o joinee por sucursal_id. Agregarlo sería duplicación
            // sin beneficio, e inflaría inserts/updates con doble
            // mantenimiento de índices. Anotado como deuda documental
            // de tasks.md (omisión del redactor, no cambio de scope).
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('generator_responsibles');
    }
};
