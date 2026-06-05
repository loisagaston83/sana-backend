<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * pickup_attachments (SANA-4) — foto(s) del retiro, almacenadas en S3. `uuid` del
 * cliente (idempotencia de subida). cascadeOnDelete con pickups. Sin operator_id:
 * tenant vía el Pickup padre.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pickup_attachments', function (Blueprint $table) {
            $table->engine = 'InnoDB';
            $table->charset = 'utf8mb4';
            $table->collation = 'utf8mb4_unicode_ci';

            $table->id();
            $table->char('uuid', 36)->unique();

            $table->foreignId('pickup_id')->constrained('pickups')->cascadeOnDelete();

            $table->enum('type', ['bags_photo', 'scale_photo']);
            $table->string('file_path');
            $table->unsignedInteger('file_size')->nullable();
            $table->string('mime_type')->nullable();
            $table->timestamp('uploaded_at')->nullable();
            $table->foreignId('uploaded_by_user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();

            $table->index('pickup_id', 'idx_pickup_attachments_pickup');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pickup_attachments');
    }
};
