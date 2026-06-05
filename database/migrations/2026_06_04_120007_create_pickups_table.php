<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pickups (SANA-4) — evento de recolección en una parada. Raíz del agregado Pickup.
 *
 * Diferencia clave vs SANA-1/2/3: `uuid` es GENERADO EN EL CLIENTE (ADR-0007 /
 * Constitución Art. III) y es la clave de idempotencia del sync (mismo uuid →
 * registro existente). `status` NO se setea por asignación masiva (máquina de
 * estados por métodos de dominio); `code` (TRQ) y el hash se asignan en el sync /
 * job, nunca offline. `completed`/`cancelled` son inmutables (Art. V).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickups', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            // uuid del CLIENTE (idempotencia). unique → reintento no duplica.
            $table->char('uuid', 36)->unique();

            $table->foreignId('operator_id')->constrained('operators')->cascadeOnDelete();
            $table->foreignId('route_id')->constrained('routes');
            $table->foreignId('sucursal_id')->constrained('generator_sucursales');
            $table->foreignId('responsible_id')->nullable()->constrained('generator_responsibles')->nullOnDelete();

            // TRQ-YYMMDD-NNNN. Se asigna al sincronizar (lock pesimista), no offline.
            // unique con NULL múltiple permitido (MySQL/SQLite) → pickups sin troquel aún.
            $table->string('code')->nullable()->unique();

            $table->enum('status', ['pending', 'arrived', 'in_progress', 'completed', 'cancelled'])->default('pending');

            // GPS + hora capturados EN CAMPO (no en el sync). decimal(10,7) WGS84.
            $table->timestamp('arrived_at')->nullable();
            $table->decimal('arrived_lat', 10, 7)->nullable();
            $table->decimal('arrived_lng', 10, 7)->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->decimal('completed_lat', 10, 7)->nullable();
            $table->decimal('completed_lng', 10, 7)->nullable();

            // Firma del responsable (base64) + sello del comprobante (S29).
            $table->text('signature_data')->nullable();
            $table->char('signature_hash', 64)->nullable();
            $table->string('troquel_pdf_url')->nullable();

            $table->enum('cancellation_reason', [
                'no_responsible_present', 'no_residues_today', 'sucursal_closed', 'refused_signature', 'other',
            ])->nullable();
            $table->text('cancellation_notes')->nullable();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['operator_id', 'route_id'], 'idx_pickups_operator_route');
            $table->index('route_id', 'idx_pickups_route');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickups');
    }
};
