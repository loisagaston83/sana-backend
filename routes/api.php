<?php

use App\Http\Controllers\Api\Account\AccountController;
use App\Http\Controllers\Api\Auth\AuthController;
use App\Http\Controllers\Api\Drivers\DriversController;
use App\Http\Controllers\Api\Generators\GeneratorsController;
use App\Http\Controllers\Api\Generators\SucursalesController;
use App\Http\Controllers\Api\Logistica\PickupRequestsController;
use App\Http\Controllers\Api\Logistica\RoutesController;
use App\Http\Controllers\Api\Logistica\RouteStopsController;
use App\Http\Controllers\Api\Logistica\RouteTemplatesController;
use App\Http\Controllers\Api\Planta\ReceptionsController;
use App\Http\Controllers\Api\Plants\PlantsController;
use App\Http\Controllers\Api\Portal\PortalController;
use App\Http\Controllers\Api\Trazabilidad\ChoferRouteController;
use App\Http\Controllers\Api\Trazabilidad\PickupAttachmentController;
use App\Http\Controllers\Api\Trazabilidad\PickupCorrectionController;
use App\Http\Controllers\Api\Trazabilidad\PickupSyncController;
use App\Http\Controllers\Api\Trazabilidad\TroquelController;
use App\Http\Controllers\Api\Users\UsersController;
use App\Http\Controllers\Api\Vehicles\VehiclesController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::get('/health', fn () => response()->json(['status' => 'ok']));

    // Auth público (sin sesión) — E3b/E3d. forgot/resend throttlean en su service;
    // login lleva throttle de ruta 6/min por IP (anti fuerza bruta, auth.md:26).
    Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:6,1')->name('auth.login');
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('auth.forgot-password');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->name('auth.reset-password');
    Route::post('/activate', [AuthController::class, 'activate'])->name('auth.activate');
    Route::post('/activate/resend', [AuthController::class, 'resendActivation'])->name('auth.activate.resend');
});

Route::prefix('v1')->middleware(['auth:sanctum'])->group(function () {
    // Auth user-level (sin contexto de operador) — E4-3.
    Route::post('/logout', [AuthController::class, 'logout'])->name('auth.logout');

    // Account (cuenta propia) — E4-4.
    Route::patch('/me/password', [AccountController::class, 'changePassword'])->name('account.change-password');
    Route::get('/me', [AccountController::class, 'me'])->name('account.me');
});

Route::prefix('v1')->middleware(['auth:sanctum', 'resolve.operator'])->group(function () {
    // T04–T09: routes requiring auth + active operator membership

    // Roles y permisos efectivos del usuario en el operador activo.
    Route::get('/me/context', [AccountController::class, 'context'])->name('account.context');

    // Recolector (SANA-4, F1): ruta publicada del día del chofer autenticado.
    // route.view_own → solo su propia ruta; el global scope aísla por operador.
    Route::get('/me/route-today', [ChoferRouteController::class, 'routeToday'])
        ->middleware('can:route.view_own')
        ->name('me.route-today');

    // Recolector (SANA-4, F2): sync idempotente de un pickup completado offline.
    Route::post('/pickups', [PickupSyncController::class, 'store'])
        ->middleware('can:pickup.complete')
        ->name('pickups.store');

    // Recolector (SANA-4, F2): foto(s) del retiro (multipart, idempotente por uuid).
    Route::post('/pickups/{uuid}/attachments', [PickupAttachmentController::class, 'store'])
        ->middleware('can:pickup.complete')
        ->name('pickups.attachments.store');

    // Recolector (SANA-4, F2b): cancelar una parada con motivo (no emite troquel).
    Route::post('/pickups/{uuid}/cancel', [PickupSyncController::class, 'cancel'])
        ->middleware('can:pickup.complete')
        ->name('pickups.cancel');

    // Administrativo (SANA-4, F5): descarga del PDF del troquel de un Pickup. Lectura
    // gateada por route.view (quien ve la ruta ve sus troqueles); streamea desde storage.
    Route::get('/pickups/{uuid}/troquel', [TroquelController::class, 'download'])
        ->middleware('can:route.view')
        ->name('pickups.troquel.download');

    // Administrativo (SANA-4, F4): correcciones post-firma con segregación de funciones.
    Route::post('/pickups/{uuid}/corrections', [PickupCorrectionController::class, 'store'])
        ->middleware('can:pickup_correction.create')
        ->name('pickups.corrections.store');
    Route::post('/pickup-corrections/{uuid}/approve', [PickupCorrectionController::class, 'decide'])
        ->middleware('can:pickup_correction.approve')
        ->name('pickup-corrections.approve');

    // Usuarios del operador activo (U-1a). authZ por permiso via can: (Gate::authorize
    // -> honra Gate::before del super-admin, ADR-0020/0015), no via permission: de Spatie.
    Route::get('users', [UsersController::class, 'index'])
        ->middleware('can:user.view')
        ->name('users.index');

    // Alta de usuario en el operador activo (F2 / ADR-0028). authZ por can:user.create;
    // rol del whitelist + activación en el UserService.
    Route::post('users', [UsersController::class, 'store'])
        ->middleware('can:user.create')
        ->name('users.store');

    // Asignación de rol operativo a un miembro del operador (ADR-0028). authZ por
    // can:role.assign; lista blanca + segregación de funciones en el UserService.
    Route::patch('users/{uuid}/role', [UsersController::class, 'assignRole'])
        ->middleware('can:role.assign')
        ->name('users.assign-role');

    // Generadores del operador activo (U-1a). Mismo stack que users index: authZ
    // por permiso via can:generator.view (Gate::authorize -> honra Gate::before del
    // super-admin, ADR-0020/0015). Aislamiento por global scope de BelongsToOperator.
    Route::get('generators', [GeneratorsController::class, 'index'])
        ->middleware('can:generator.view')
        ->name('generators.index');
    Route::get('generators/{uuid}', [GeneratorsController::class, 'show'])
        ->middleware('can:generator.view')
        ->name('generators.show');
    Route::post('generators', [GeneratorsController::class, 'store'])
        ->middleware('can:generator.create')
        ->name('generators.store');
    Route::match(['put', 'patch'], 'generators/{uuid}', [GeneratorsController::class, 'update'])
        ->middleware('can:generator.update')
        ->name('generators.update');

    // Sucursales del generador (parte del agregado Generator; reusa permiso
    // generator.view). Lectura: listado anidado + detalle. Prerequisito del selector
    // de paradas del front de rutas (SANA-3). Escritura → follow-up.
    Route::get('generators/{uuid}/sucursales', [SucursalesController::class, 'index'])
        ->middleware('can:generator.view')
        ->name('generators.sucursales.index');
    Route::get('sucursales/{uuid}', [SucursalesController::class, 'show'])
        ->middleware('can:generator.view')
        ->name('sucursales.show');
    Route::post('generators/{uuid}/sucursales', [SucursalesController::class, 'store'])
        ->middleware('can:generator.update')
        ->name('generators.sucursales.store');
    Route::match(['put', 'patch'], 'sucursales/{uuid}', [SucursalesController::class, 'update'])
        ->middleware('can:generator.update')
        ->name('sucursales.update');
    Route::delete('sucursales/{uuid}', [SucursalesController::class, 'destroy'])
        ->middleware('can:generator.delete')
        ->name('sucursales.destroy');

    // Vehiculos del operador activo (U-1a). Mismo stack que generators index: authZ
    // por permiso via can:vehicle.view (Gate::authorize -> honra Gate::before del
    // super-admin, ADR-0020/0015). Aislamiento por global scope de BelongsToOperator.
    Route::get('vehicles', [VehiclesController::class, 'index'])
        ->middleware('can:vehicle.view')
        ->name('vehicles.index');
    Route::get('vehicles/{uuid}', [VehiclesController::class, 'show'])
        ->middleware('can:vehicle.view')
        ->name('vehicles.show');
    Route::post('vehicles', [VehiclesController::class, 'store'])
        ->middleware('can:vehicle.create')
        ->name('vehicles.store');
    Route::match(['put', 'patch'], 'vehicles/{uuid}', [VehiclesController::class, 'update'])
        ->middleware('can:vehicle.update')
        ->name('vehicles.update');

    // Choferes del operador activo (U-1a). Mismo stack que vehicles index: authZ por
    // permiso via can:driver.view (Gate::authorize -> honra Gate::before del
    // super-admin, ADR-0020/0015). Aislamiento por global scope de BelongsToOperator.
    Route::get('drivers', [DriversController::class, 'index'])
        ->middleware('can:driver.view')
        ->name('drivers.index');
    Route::get('drivers/{uuid}', [DriversController::class, 'show'])
        ->middleware('can:driver.view')
        ->name('drivers.show');
    Route::post('drivers', [DriversController::class, 'store'])
        ->middleware('can:driver.create')
        ->name('drivers.store');
    Route::match(['put', 'patch'], 'drivers/{uuid}', [DriversController::class, 'update'])
        ->middleware('can:driver.update')
        ->name('drivers.update');

    // Plantas de tratamiento del operador activo (U-1a). Mismo stack que los demas
    // index: authZ por permiso via can:plant.view (Gate::authorize -> honra
    // Gate::before del super-admin, ADR-0020/0015). Aislamiento por global scope.
    Route::get('plants', [PlantsController::class, 'index'])
        ->middleware('can:plant.view')
        ->name('plants.index');
    Route::get('plants/{uuid}', [PlantsController::class, 'show'])
        ->middleware('can:plant.view')
        ->name('plants.show');
    Route::post('plants', [PlantsController::class, 'store'])
        ->middleware('can:plant.create')
        ->name('plants.store');
    Route::match(['put', 'patch'], 'plants/{uuid}', [PlantsController::class, 'update'])
        ->middleware('can:plant.update')
        ->name('plants.update');

    // Rutas de recolección del operador activo (SANA-3, dominio Logística). authZ por
    // permiso via can:route.* (Gate::authorize -> honra Gate::before del super-admin).
    // status NO se edita por PATCH: las transiciones son endpoints de acción (ADR-0023).
    Route::get('routes', [RoutesController::class, 'index'])
        ->middleware('can:route.view')
        ->name('routes.index');
    Route::post('routes', [RoutesController::class, 'store'])
        ->middleware('can:route.create')
        ->name('routes.store');
    Route::get('routes/{uuid}', [RoutesController::class, 'show'])
        ->middleware('can:route.view')
        ->name('routes.show');
    Route::match(['put', 'patch'], 'routes/{uuid}', [RoutesController::class, 'update'])
        ->middleware('can:route.update')
        ->name('routes.update');
    Route::delete('routes/{uuid}', [RoutesController::class, 'destroy'])
        ->middleware('can:route.delete')
        ->name('routes.destroy');
    Route::put('routes/{uuid}/stops', [RouteStopsController::class, 'update'])
        ->middleware('can:route.update')
        ->name('routes.stops.update');
    Route::post('routes/{uuid}/publish', [RoutesController::class, 'publish'])
        ->middleware('can:route.publish')
        ->name('routes.publish');
    Route::post('routes/{uuid}/close', [RoutesController::class, 'close'])
        ->middleware('can:route.close')
        ->name('routes.close');

    // Plantillas recurrentes (SANA-3, US2). La materialización a rutas concretas la
    // hace el comando routes:materialize (ADR-0024), no un endpoint.
    Route::get('route-templates', [RouteTemplatesController::class, 'index'])
        ->middleware('can:route_template.view')
        ->name('route-templates.index');
    Route::post('route-templates', [RouteTemplatesController::class, 'store'])
        ->middleware('can:route_template.create')
        ->name('route-templates.store');
    Route::get('route-templates/{uuid}', [RouteTemplatesController::class, 'show'])
        ->middleware('can:route_template.view')
        ->name('route-templates.show');
    Route::match(['put', 'patch'], 'route-templates/{uuid}', [RouteTemplatesController::class, 'update'])
        ->middleware('can:route_template.update')
        ->name('route-templates.update');
    Route::delete('route-templates/{uuid}', [RouteTemplatesController::class, 'destroy'])
        ->middleware('can:route_template.delete')
        ->name('route-templates.destroy');
    Route::put('route-templates/{uuid}/stops', [RouteTemplatesController::class, 'updateStops'])
        ->middleware('can:route_template.update')
        ->name('route-templates.stops.update');

    // Portal del Generador (SANA-9): el cliente ve y descarga SUS troqueles. authZ por
    // can:troquel.view; el scoping al generador del usuario lo hace el PortalService.
    // 'download' va ANTES de nada ambiguo; el {uuid} es del pickup.
    Route::get('/portal/troqueles', [PortalController::class, 'troqueles'])
        ->middleware('can:troquel.view')
        ->name('portal.troqueles');
    Route::get('/portal/troqueles/{uuid}/download', [PortalController::class, 'download'])
        ->middleware('can:troquel.view')
        ->name('portal.troqueles.download');

    // Operador de planta (SANA-5): recepción y reconciliación de peso de un Pickup
    // completado. Lectura y apertura gateadas por reception.create; reconciliar (pesar) por
    // reception.reconcile. El rol Operador tiene ambos permisos (sin segregación, D-SANA5-1);
    // se usa una sola ability por ruta porque el middleware can: no soporta OR (a,b lo lee
    // como ability+modelo). Aislamiento por el global scope de BelongsToOperator.
    // pending-pickups va ANTES de {uuid} para que no lo capture como parámetro.
    Route::get('receptions', [ReceptionsController::class, 'index'])
        ->middleware('can:reception.create')
        ->name('receptions.index');
    Route::get('receptions/pending-pickups', [ReceptionsController::class, 'pendingPickups'])
        ->middleware('can:reception.create')
        ->name('receptions.pending-pickups');
    Route::get('receptions/{uuid}', [ReceptionsController::class, 'show'])
        ->middleware('can:reception.create')
        ->name('receptions.show');
    Route::post('receptions', [ReceptionsController::class, 'store'])
        ->middleware('can:reception.create')
        ->name('receptions.store');
    Route::patch('receptions/{uuid}/reconcile', [ReceptionsController::class, 'reconcile'])
        ->middleware('can:reception.reconcile')
        ->name('receptions.reconcile');

    // Solicitudes de recolección bajo demanda (SANA-3, US4).
    Route::get('pickup-requests', [PickupRequestsController::class, 'index'])
        ->middleware('can:pickup_request.view')
        ->name('pickup-requests.index');
    Route::post('pickup-requests', [PickupRequestsController::class, 'store'])
        ->middleware('can:pickup_request.create')
        ->name('pickup-requests.store');
    Route::match(['put', 'patch'], 'pickup-requests/{uuid}', [PickupRequestsController::class, 'update'])
        ->middleware('can:pickup_request.update')
        ->name('pickup-requests.update');
    Route::delete('pickup-requests/{uuid}', [PickupRequestsController::class, 'destroy'])
        ->middleware('can:pickup_request.delete')
        ->name('pickup-requests.destroy');
    Route::post('pickup-requests/{uuid}/assign', [PickupRequestsController::class, 'assign'])
        ->middleware('can:pickup_request.assign')
        ->name('pickup-requests.assign');
    Route::post('pickup-requests/{uuid}/cancel', [PickupRequestsController::class, 'cancel'])
        ->middleware('can:pickup_request.cancel')
        ->name('pickup-requests.cancel');
});
