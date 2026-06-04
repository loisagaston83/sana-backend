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
}
