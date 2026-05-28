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
        Schema::table('users', function (Blueprint $table) {
            // T01-C / data-model §1: usuarios globales con pertenencia n:m a operadores
            // vía operator_user. NO lleva operator_id.
            //
            // `uuid` se agrega directamente unique NOT NULL sin backfill porque la tabla
            // `users` está vacía en TODOS los entornos al momento de aplicar esta migración
            // (los seeders son T02, aún no ejecutados). Si en el futuro `users` tuviera
            // filas antes de un ALTER similar, este patrón NO es seguro y requeriría:
            //   1) agregar nullable, 2) backfill con UUIDs, 3) ALTER a NOT NULL + unique.
            //
            // `->after(...)` es cosmético en MySQL y se ignora en SQLite.
            $table->char('uuid', 36)->unique()->after('id');

            $table->enum('status', ['active', 'suspended', 'pending_activation'])
                ->default('pending_activation')
                ->after('remember_token');

            $table->timestamp('activated_at')->nullable()->after('status');
            $table->timestamp('last_login_at')->nullable()->after('activated_at');
            $table->unsignedInteger('failed_login_attempts')->default(0)->after('last_login_at');
            $table->timestamp('locked_until')->nullable()->after('failed_login_attempts');

            $table->softDeletes()->after('updated_at');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropSoftDeletes();
            $table->dropColumn([
                'locked_until',
                'failed_login_attempts',
                'last_login_at',
                'activated_at',
                'status',
                'uuid',
            ]);
        });
    }
};
