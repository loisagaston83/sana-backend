<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pickup_items (SANA-4) — detalle por tipo de residuo de un Pickup (bolsas, peso).
 * `uuid` del cliente (parte del payload offline). cascadeOnDelete con pickups (parte
 * del agregado); residue_type_id restrictOnDelete (catálogo global, patrón 15).
 * Sin operator_id: el tenant se resuelve vía el Pickup padre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_items', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->char('uuid', 36)->unique();

            $table->foreignId('pickup_id')->constrained('pickups')->cascadeOnDelete();
            $table->foreignId('residue_type_id')->constrained('residue_types')->restrictOnDelete();

            $table->unsignedSmallInteger('bag_count');
            $table->decimal('declared_weight_kg', 8, 2);
            $table->text('notes')->nullable();

            $table->timestamps();

            $table->index('pickup_id', 'idx_pickup_items_pickup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_items');
    }
};
