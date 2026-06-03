<?php

namespace App\Auth;

final class Permissions
{
    // Users
    const USER_VIEW    = 'user.view';
    const USER_CREATE  = 'user.create';
    const USER_UPDATE  = 'user.update';
    const USER_SUSPEND = 'user.suspend';

    // Generators
    const GENERATOR_VIEW     = 'generator.view';
    const GENERATOR_CREATE   = 'generator.create';
    const GENERATOR_UPDATE   = 'generator.update';
    const GENERATOR_DELETE   = 'generator.delete';
    const GENERATOR_ACTIVATE = 'generator.activate';

    // Fleet — Vehicles
    const VEHICLE_VIEW   = 'vehicle.view';
    const VEHICLE_CREATE = 'vehicle.create';
    const VEHICLE_UPDATE = 'vehicle.update';
    const VEHICLE_DELETE = 'vehicle.delete';

    // Fleet — Drivers
    const DRIVER_VIEW   = 'driver.view';
    const DRIVER_CREATE = 'driver.create';
    const DRIVER_UPDATE = 'driver.update';
    const DRIVER_DELETE = 'driver.delete';

    // Plants
    const PLANT_VIEW   = 'plant.view';
    const PLANT_CREATE = 'plant.create';
    const PLANT_UPDATE = 'plant.update';
    const PLANT_DELETE = 'plant.delete';

    // Recolector (SANA-3/4 prep)
    const ROUTE_VIEW_OWN  = 'route.view_own';
    const PICKUP_CREATE   = 'pickup.create';
    const PICKUP_COMPLETE = 'pickup.complete';

    // Operador de planta (SANA-5 prep)
    const RECEPTION_CREATE    = 'reception.create';
    const RECEPTION_RECONCILE = 'reception.reconcile';

    // Gerencia (SANA-7/8 prep)
    const DASHBOARD_VIEW  = 'dashboard.view';
    const REPORT_VIEW_ALL = 'report.view_all';

    // Generador (SANA-9 prep)
    const TROQUEL_VIEW = 'troquel.view';
    const REPORT_VIEW  = 'report.view';

    /**
     * Catálogo completo de permisos (las 30 constantes) como array de strings.
     * Encapsula la reflection acá, la clase dueña de las constantes (mismo patrón
     * que PermissionSeeder). Fuente única para "todos los permisos".
     */
    public static function all(): array
    {
        return array_values((new \ReflectionClass(self::class))->getConstants());
    }
}
