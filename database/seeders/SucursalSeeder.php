<?php

namespace Database\Seeders;

use App\Models\Generator;
use App\Models\GeneratorResponsible;
use App\Models\GeneratorSucursal;
use Illuminate\Database\Seeder;

/**
 * Siembra una sucursal de DEMO para CADA generador (Operadores A y B), con UN responsable
 * activo cada una, de modo que cualquier ruta que se arme por la app tenga sucursales con
 * responsable (select "Responsable que firma" de la PWA, F2). Sin esto, las sucursales
 * quedan sin responsable y ese select aparece vacío.
 *
 * Datos DETERMINISTAS derivados del generador (alias = razón social + sede; coordenadas
 * CABA con offset por índice), NO la factory (que crea Operator/Generator propios y usa
 * datos aleatorios incompatibles con la idempotencia). El operator_id NO se setea: lo
 * heredan tanto la sucursal (del Generator) como el responsable (de la sucursal) vía
 * N4-padre. Idempotente (firstOrCreate por generator_id + alias y por sucursal_id + email).
 * Envuelto en withoutAuditing, igual que el resto del set base.
 *
 * Depende de GeneratorSeeder: corre DESPUÉS en DatabaseSeeder. Recorre TODOS los
 * generadores existentes, así cubre cualquier generador sembrado.
 */
class SucursalSeeder extends Seeder
{
    /** Centro aproximado de CABA; cada sucursal se desplaza por índice (demo). */
    private const BASE_LAT = -34.6037;

    private const BASE_LNG = -58.3816;

    private const WINDOWS = ['08-12', '09-13', '14-17', '10-13'];

    public function run(): void
    {
        GeneratorSucursal::withoutAuditing(function () {
            $index = 0;

            foreach (Generator::orderBy('id')->get() as $generator) {
                $lat = self::BASE_LAT + $index * 0.004;
                $lng = self::BASE_LNG - $index * 0.004;

                $sucursal = GeneratorSucursal::firstOrCreate(
                    ['generator_id' => $generator->id, 'alias' => $generator->business_name.' — Casa Central'],
                    [
                        'address_street' => 'Av. Demo',
                        'address_number' => (string) (1000 + $index * 50),
                        'address_city' => 'CABA',
                        'address_province' => 'Buenos Aires',
                        'address_postal_code' => sprintf('C%04d', 1000 + $index),
                        'latitude' => number_format($lat, 7, '.', ''),
                        'longitude' => number_format($lng, 7, '.', ''),
                        'pickup_window' => self::WINDOWS[$index % count(self::WINDOWS)],
                        'jurisdiction' => 'caba',
                    ],
                );

                // Un responsable activo por sucursal (firma del troquel, F2). operator_id se
                // hereda de la sucursal (N4-padre); idempotente por sucursal_id + email.
                GeneratorResponsible::firstOrCreate(
                    ['sucursal_id' => $sucursal->id, 'email' => 'responsable.suc'.$sucursal->id.'@sana.local'],
                    [
                        'name' => 'Responsable '.$generator->business_name,
                        'dni' => sprintf('5%07d', $index),
                        'role' => 'Encargado',
                        'active' => true,
                    ],
                );

                $index++;
            }
        }, globally: true);
    }
}
