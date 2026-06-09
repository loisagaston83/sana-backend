<?php

namespace App\Auth;

final class Permissions
{
    // Users
    const USER_VIEW = 'user.view';

    const USER_CREATE = 'user.create';

    const USER_UPDATE = 'user.update';

    const USER_SUSPEND = 'user.suspend';

    // Authz — asignación de roles a usuarios del operador (ADR-0028). Separado de user.*:
    // editar datos del usuario != cambiar su autorización. Lo porta el Administrativo.
    const ROLE_ASSIGN = 'role.assign';

    // Generators
    const GENERATOR_VIEW = 'generator.view';

    const GENERATOR_CREATE = 'generator.create';

    const GENERATOR_UPDATE = 'generator.update';

    const GENERATOR_DELETE = 'generator.delete';

    const GENERATOR_ACTIVATE = 'generator.activate';

    // Fleet — Vehicles
    const VEHICLE_VIEW = 'vehicle.view';

    const VEHICLE_CREATE = 'vehicle.create';

    const VEHICLE_UPDATE = 'vehicle.update';

    const VEHICLE_DELETE = 'vehicle.delete';

    // Fleet — Drivers
    const DRIVER_VIEW = 'driver.view';

    const DRIVER_CREATE = 'driver.create';

    const DRIVER_UPDATE = 'driver.update';

    const DRIVER_DELETE = 'driver.delete';

    // Plants
    const PLANT_VIEW = 'plant.view';

    const PLANT_CREATE = 'plant.create';

    const PLANT_UPDATE = 'plant.update';

    const PLANT_DELETE = 'plant.delete';

    // Recolector (SANA-3/4 prep)
    const ROUTE_VIEW_OWN = 'route.view_own';

    const PICKUP_CREATE = 'pickup.create';

    const PICKUP_COMPLETE = 'pickup.complete';

    // Logística — Routes (SANA-3)
    const ROUTE_VIEW = 'route.view';

    const ROUTE_CREATE = 'route.create';

    const ROUTE_UPDATE = 'route.update';

    const ROUTE_PUBLISH = 'route.publish';

    const ROUTE_CLOSE = 'route.close';

    const ROUTE_DELETE = 'route.delete';

    // Logística — RouteTemplates (SANA-3)
    const ROUTE_TEMPLATE_VIEW = 'route_template.view';

    const ROUTE_TEMPLATE_CREATE = 'route_template.create';

    const ROUTE_TEMPLATE_UPDATE = 'route_template.update';

    const ROUTE_TEMPLATE_DELETE = 'route_template.delete';

    // Logística — PickupRequests (SANA-3)
    const PICKUP_REQUEST_VIEW = 'pickup_request.view';

    const PICKUP_REQUEST_CREATE = 'pickup_request.create';

    const PICKUP_REQUEST_UPDATE = 'pickup_request.update';

    const PICKUP_REQUEST_DELETE = 'pickup_request.delete';

    const PICKUP_REQUEST_ASSIGN = 'pickup_request.assign';

    const PICKUP_REQUEST_CANCEL = 'pickup_request.cancel';

    // Trazabilidad — PickupCorrections (SANA-4). Acción del Administrativo: la
    // corrección de un Pickup inmutable la registra un Administrativo y la aprueba
    // OTRO distinto del que la registró (segregación de funciones, flujo F4). Ambos
    // permisos viven en el rol Administrativo; la regla "aprobador ≠ solicitante" es
    // de negocio (en el service), no se modela separando permisos.
    const PICKUP_CORRECTION_CREATE = 'pickup_correction.create';

    const PICKUP_CORRECTION_APPROVE = 'pickup_correction.approve';

    // Operador de planta (SANA-5 prep)
    const RECEPTION_CREATE = 'reception.create';

    const RECEPTION_RECONCILE = 'reception.reconcile';

    // Gerencia (SANA-7/8 prep)
    const DASHBOARD_VIEW = 'dashboard.view';

    const REPORT_VIEW_ALL = 'report.view_all';

    // Generador (SANA-9 prep)
    const TROQUEL_VIEW = 'troquel.view';

    const REPORT_VIEW = 'report.view';

    /**
     * Catálogo completo de permisos (todas las constantes) como array de strings.
     * Encapsula la reflection acá, la clase dueña de las constantes (mismo patrón
     * que PermissionSeeder). Fuente única para "todos los permisos".
     */
    public static function all(): array
    {
        return array_values((new \ReflectionClass(self::class))->getConstants());
    }
}
