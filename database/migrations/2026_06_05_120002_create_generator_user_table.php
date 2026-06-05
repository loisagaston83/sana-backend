<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * generator_user (SANA-9) — vínculo entre un usuario de PORTAL (rol Generador) y la(s)
 * entidad(es) Generator que representa. Permite que el portal muestre solo SUS troqueles.
 *
 * Multi-nivel sobre el multi-tenant de operador (S7): un usuario puede representar a N
 * generadores dentro del operador, y un generador puede tener varios usuarios de portal.
 * El operador del generador ya está en `generators.operator_id`; este pivote no lo repite.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('generator_user', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->foreignId('generator_id')->constrained('generators')->cascadeOnDelete();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['generator_id', 'user_id'], 'idx_generator_user');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('generator_user');
    }
};
