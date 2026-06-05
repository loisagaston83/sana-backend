<?php

namespace App\Services\Logistica;

use App\Exceptions\Logistica\RouteTransitionException;
use App\Models\Driver;
use App\Models\GeneratorSucursal;
use App\Models\Pickup;
use App\Models\Plant;
use App\Models\Route;
use App\Models\RouteStop;
use App\Models\Vehicle;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Capa de dominio del vertical Routes (Logística). Encapsula la query y la máquina de
 * estados (ADR-0023). El scoping por operador lo provee el global scope de
 * BelongsToOperator sobre el operador bindeado por resolve.operator: NO se filtra a
 * mano ni se recibe el operador por parámetro.
 *
 * Las FKs entrantes (plant/driver/vehicle/sucursal) llegan como uuid ya validado
 * cross-tenant en el FormRequest; acá se resuelven a id dentro del scope del operador.
 */
class RouteService
{
    /**
     * Rutas del operador activo, más recientes primero. Filtro opcional por status.
     *
     * @return Collection<int, Route>
     */
    public function listForActiveOperator(?string $status = null): Collection
    {
        return Route::query()
            ->when($status !== null, fn ($q) => $q->where('status', $status))
            // driver.user: el email del chofer se muestra en el listado (RouteResource).
            ->with(['plant', 'driver.user', 'vehicle'])
            // Conteos para el progreso del listado: paradas planificadas + pickups
            // resueltos (completados / cancelados). El global scope de operador aplica
            // también a las subqueries de pickups (aislamiento multi-tenant).
            ->withCount([
                'stops',
                'pickups as completed_pickups_count' => fn ($q) => $q->where('status', Pickup::STATUS_COMPLETED),
                'pickups as cancelled_pickups_count' => fn ($q) => $q->where('status', Pickup::STATUS_CANCELLED),
            ])
            ->orderByDesc('scheduled_at')
            ->get();
    }

    public function findForActiveOperator(string $uuid): Route
    {
        return Route::where('uuid', $uuid)
            // pickups.items: progreso por parada (estado, troquel, peso) que ve el admin.
            ->with(['plant', 'driver', 'vehicle', 'stops.sucursal', 'pickups.items'])
            ->firstOrFail();
    }

    /**
     * Crea una ruta ad-hoc en estado draft (default DB) con sus paradas, en transacción.
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Route
    {
        return DB::transaction(function () use ($data) {
            $route = Route::create([
                'plant_id' => $this->plantId($data['plant_uuid']),
                'driver_id' => isset($data['driver_uuid']) ? $this->driverId($data['driver_uuid']) : null,
                'vehicle_id' => isset($data['vehicle_uuid']) ? $this->vehicleId($data['vehicle_uuid']) : null,
                'scheduled_at' => $data['scheduled_at'],
                'notes' => $data['notes'] ?? null,
            ]);

            if (! empty($data['stops'])) {
                $this->replaceStops($route, $data['stops']);
            }

            return $this->findForActiveOperator($route->uuid);
        });
    }

    /**
     * Edita una ruta SOLO mientras está en draft (FR-007). Si no, route.locked.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(string $uuid, array $data): Route
    {
        $route = $this->findForActiveOperator($uuid);
        $this->assertDraft($route);

        $route->update([
            'plant_id' => array_key_exists('plant_uuid', $data) ? $this->plantId($data['plant_uuid']) : $route->plant_id,
            'driver_id' => array_key_exists('driver_uuid', $data) ? $this->driverId($data['driver_uuid']) : $route->driver_id,
            'vehicle_id' => array_key_exists('vehicle_uuid', $data) ? $this->vehicleId($data['vehicle_uuid']) : $route->vehicle_id,
            'scheduled_at' => $data['scheduled_at'] ?? $route->scheduled_at,
            'notes' => array_key_exists('notes', $data) ? $data['notes'] : $route->notes,
        ]);

        return $this->findForActiveOperator($uuid);
    }

    public function delete(string $uuid): void
    {
        $route = $this->findForActiveOperator($uuid);
        $this->assertDraft($route);
        $route->delete();
    }

    /**
     * Reemplaza el set completo de paradas (sync). Solo en draft.
     *
     * @param  array<int, array<string, mixed>>  $stops
     */
    public function syncStops(string $uuid, array $stops): Route
    {
        $route = $this->findForActiveOperator($uuid);
        $this->assertDraft($route);

        DB::transaction(fn () => $this->replaceStops($route, $stops));

        return $this->findForActiveOperator($uuid);
    }

    /**
     * Transición draft → published. Aplica la guarda completa (ADR-0023 / ADR-0013).
     */
    public function publish(string $uuid): Route
    {
        $route = $this->findForActiveOperator($uuid);

        if (! $route->isDraft()) {
            throw RouteTransitionException::invalidState($route->status);
        }

        $this->assertPublishable($route);

        return DB::transaction(function () use ($route, $uuid) {
            $route->markPublished();

            return $this->findForActiveOperator($uuid);
        });
    }

    /**
     * Transición completed → closed.
     */
    public function close(string $uuid): Route
    {
        $route = $this->findForActiveOperator($uuid);

        if ($route->status !== Route::STATUS_COMPLETED) {
            throw RouteTransitionException::invalidState($route->status);
        }

        $route->markClosed();

        return $this->findForActiveOperator($uuid);
    }

    /**
     * Guarda de publicación (FR-005). El bloqueo automático (routes:publish-due)
     * reutiliza esta misma guarda (ADR-0024).
     */
    public function assertPublishable(Route $route): void
    {
        $route->loadMissing(['operator', 'stops.sucursal.generator', 'vehicle.residueTypes', 'plant.residueTypes']);

        if ($route->stops->isEmpty()) {
            throw RouteTransitionException::noStops();
        }

        if ($route->driver_id === null || $route->vehicle_id === null) {
            throw RouteTransitionException::missingAssignment();
        }

        // CAA del operador DE LA RUTA (no del ambiente): así la guarda funciona igual en
        // el request (HTTP) y en el comando routes:publish-due (consola, sin operador
        // bindeado). Vencido = fecha anterior a hoy (vence "al cierre del día").
        if ($this->caaExpired($route->operator?->caa_expires_at)) {
            throw RouteTransitionException::caaExpired('operador');
        }

        // CAA de cada generador de las paradas (doble régimen, ADR-0013).
        foreach ($route->stops as $stop) {
            $generator = $stop->sucursal?->generator;
            if ($generator !== null && $this->caaExpired($generator->caa_expires_at)) {
                throw RouteTransitionException::caaExpired("generador {$generator->business_name}");
            }
        }

        // Compatibilidad: todo tipo de residuo del vehículo debe ser tratable por la
        // planta destino. La dimensión "tipos esperados por parada" queda diferida
        // (research §I: depende de contracts/SANA-6).
        $vehicleTypes = $route->vehicle->residueTypes->pluck('id');
        if ($vehicleTypes->isNotEmpty()) {
            $plantTypes = $route->plant->residueTypes->pluck('id');
            if ($vehicleTypes->diff($plantTypes)->isNotEmpty()) {
                throw RouteTransitionException::incompatibleResidue();
            }
        }
    }

    private function assertDraft(Route $route): void
    {
        if (! $route->isDraft()) {
            throw RouteTransitionException::locked();
        }
    }

    /**
     * @param  array<int, array<string, mixed>>  $stops
     */
    private function replaceStops(Route $route, array $stops): void
    {
        // Hard delete: el unique (route_id, sequence_order) no excluye soft-deleted,
        // así que un sync que reusa el mismo orden chocaría. Las paradas son parte del
        // agregado de la ruta, no entidades de vida propia.
        $route->stops()->forceDelete();

        foreach ($stops as $stop) {
            RouteStop::create([
                'route_id' => $route->id,
                'sucursal_id' => $this->sucursalId($stop['sucursal_uuid']),
                'sequence_order' => $stop['sequence_order'],
                'estimated_duration_min' => $stop['estimated_duration_min'] ?? null,
            ]);
        }
    }

    private function caaExpired(mixed $value): bool
    {
        return $value !== null && Carbon::parse($value)->lt(Carbon::today());
    }

    private function plantId(string $uuid): int
    {
        return Plant::where('uuid', $uuid)->firstOrFail()->id;
    }

    private function driverId(string $uuid): int
    {
        return Driver::where('uuid', $uuid)->firstOrFail()->id;
    }

    private function vehicleId(string $uuid): int
    {
        return Vehicle::where('uuid', $uuid)->firstOrFail()->id;
    }

    private function sucursalId(string $uuid): int
    {
        return GeneratorSucursal::where('uuid', $uuid)->firstOrFail()->id;
    }
}
