<?php

namespace App\Services\Plants;

use App\Models\Plant;
use Illuminate\Database\Eloquent\Collection;

/**
 * Capa de dominio del vertical Plants. Encapsula la query; el controller queda
 * delgado (pide y devuelve el Resource).
 */
class PlantService
{
    /**
     * Plantas del operador ACTIVO, ordenadas por name. El scoping por operator_id lo
     * provee el global scope de BelongsToOperator (lee el operador bindeado por
     * resolve.operator): NO se filtra a mano ni se recibe el operador por parametro.
     * Plant es hijo DIRECTO del Operator, igual que Vehicle/Driver. Sin filtro de
     * active: se listan activas e inactivas.
     *
     * @return Collection<int, Plant>
     */
    public function listForActiveOperator(): Collection
    {
        return Plant::orderBy('name')->get();
    }
}
