<?php

namespace App\Services\Generators;

use App\Models\Generator;
use Illuminate\Database\Eloquent\Collection;

/**
 * Capa de dominio del vertical Generators. Encapsula la query; el controller queda
 * delgado (pide y devuelve el Resource).
 */
class GeneratorService
{
    /**
     * Generadores del operador ACTIVO, ordenados por business_name. El scoping por
     * operator_id lo provee el global scope de BelongsToOperator (lee el operador
     * bindeado por resolve.operator): NO se filtra a mano ni se recibe el operador
     * por parametro. A diferencia de Users (membresia M:N), Generator es hijo
     * DIRECTO del Operator, asi que el global scope alcanza. Sin filtro de status:
     * se listan todos los estados (decision P1).
     *
     * @return Collection<int, Generator>
     */
    public function listForActiveOperator(): Collection
    {
        return Generator::orderBy('business_name')->get();
    }
}
