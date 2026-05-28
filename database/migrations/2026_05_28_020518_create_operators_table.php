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
        Schema::create('operators', function (Blueprint $table) {
            // Tenant raíz (T01-B): sin operator_id, sin soft delete (data-model §1).
            // Motor/charset explícitos por regla del header de T01; SQLite los ignora.
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->char('uuid', 36)->unique();
            $table->string('business_name');
            $table->string('cuit')->unique();
            $table->string('caa_number')->nullable();
            $table->date('caa_expires_at')->nullable();
            $table->string('municipal_license')->nullable();
            $table->string('provincial_license')->nullable();
            $table->string('default_timezone')->default('America/Argentina/Buenos_Aires');
            $table->string('default_currency')->default('ARS');
            $table->string('logo_url')->nullable();
            $table->enum('status', ['active', 'suspended'])->default('active');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('operators');
    }
};
