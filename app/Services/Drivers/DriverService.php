<?php

namespace App\Services\Drivers;

use App\Models\Driver;
use Illuminate\Database\Eloquent\Collection;

/**
 * Capa de dominio del vertical Drivers. Encapsula la query; el controller queda
 * delgado (pide y devuelve el Resource).
 */
class DriverService
{
    /**
     * Choferes del operador ACTIVO, ordenados por last_name. El scoping por
     * operator_id lo provee el global scope de BelongsToOperator (lee el operador
     * bindeado por resolve.operator): NO se filtra a mano ni se recibe el operador
     * por parametro. Driver es hijo DIRECTO del Operator, igual que Vehicle. Sin
     * filtro de status: se listan todos los estados.
     *
     * @return Collection<int, Driver>
     */
    public function listForActiveOperator(): Collection
    {
        return Driver::orderBy('last_name')->get();
    }
}
