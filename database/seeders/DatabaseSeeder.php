<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Orden: permisos + rol super-admin, luego operadores (ancla del rol), luego
     * el usuario super-admin (depende de ambos).
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            OperatorSeeder::class,
            SuperAdminSeeder::class,
        ]);
    }
}
