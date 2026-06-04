<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     *
     * Orden: permisos + rol super-admin, luego operadores (ancla del rol), luego
     * el usuario super-admin (depende de ambos). ResidueTypeSeeder es catálogo
     * global sin FK → orden no crítico, va junto a los demás globales.
     * GeneratorSeeder y VehicleSeeder dependen de OperatorSeeder (anclan sus demos
     * en A/B) → van después de aquel. UserSeeder va último: depende de roles de
     * negocio + operadores ya sembrados.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            OperatorSeeder::class,
            ResidueTypeSeeder::class,
            GeneratorSeeder::class,
            VehicleSeeder::class,
            SuperAdminSeeder::class,
            UserSeeder::class,
        ]);
    }
}
