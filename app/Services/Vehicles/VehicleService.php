<?php

namespace App\Services\Vehicles;

use App\Models\Vehicle;
use Illuminate\Database\Eloquent\Collection;

/**
 * Capa de dominio del vertical Vehicles. Encapsula la query; el controller queda
 * delgado (pide y devuelve el Resource).
 */
class VehicleService
{
    /**
     * Vehiculos del operador ACTIVO, ordenados por plate. El scoping por operator_id
     * lo provee el global scope de BelongsToOperator (lee el operador bindeado por
     * resolve.operator): NO se filtra a mano ni se recibe el operador por parametro.
     * Vehicle es hijo DIRECTO del Operator, igual que Generator. Sin filtro de
     * status: se listan todos los estados.
     *
     * @return Collection<int, Vehicle>
     */
    public function listForActiveOperator(): Collection
    {
        return Vehicle::orderBy('plate')->get();
    }

    /**
     * Vehiculo del operador ACTIVO por uuid. El global scope acota al operador
     * bindeado -> uuid de otro operador NO matchea y firstOrFail lanza 404.
     */
    public function findForActiveOperator(string $uuid): Vehicle
    {
        return Vehicle::where('uuid', $uuid)->firstOrFail();
    }

    /**
     * Crea un Vehiculo en el operador ACTIVO. operator_id lo setea BelongsToOperator.
     * refresh() recarga los defaults DB (p. ej. status 'active').
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Vehicle
    {
        return Vehicle::create($data)->refresh();
    }

    /**
     * Actualiza un Vehiculo del operador ACTIVO (resuelto + scopeado por uuid).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(string $uuid, array $data): Vehicle
    {
        $vehicle = $this->findForActiveOperator($uuid);
        $vehicle->update($data);

        return $vehicle->refresh();
    }
}
