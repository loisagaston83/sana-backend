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
     * GeneratorSeeder, VehicleSeeder, DriverSeeder y PlantSeeder dependen de
     * OperatorSeeder (anclan sus demos en A/B); DriverSeeder ademas depende de
     * RoleSeeder (rol Recolector de sus users) → van después de aquellos. SucursalSeeder
     * depende de GeneratorSeeder (cuelga de sus generadores activos) → va después.
     * UserSeeder va último: depende de roles de negocio + operadores ya sembrados.
     */
    public function run(): void
    {
        $this->call([
            PermissionSeeder::class,
            RoleSeeder::class,
            OperatorSeeder::class,
            ResidueTypeSeeder::class,
            GeneratorSeeder::class,
            SucursalSeeder::class,
            VehicleSeeder::class,
            DriverSeeder::class,
            PickupTagSeeder::class,
            PlantSeeder::class,
            SuperAdminSeeder::class,
            UserSeeder::class,
        ]);
    }
}
