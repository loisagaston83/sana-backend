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

    /**
     * Generador del operador ACTIVO por uuid. El global scope de BelongsToOperator
     * acota al operador bindeado -> un uuid de otro operador NO matchea y firstOrFail
     * lanza ModelNotFoundException (404), sin filtrar existencia cross-tenant.
     */
    public function findForActiveOperator(string $uuid): Generator
    {
        return Generator::where('uuid', $uuid)->firstOrFail();
    }

    /**
     * Crea un Generador en el operador ACTIVO. operator_id NO viene en $data: lo setea
     * BelongsToOperator en el hook creating desde el operador bindeado (ADR-0003/0016).
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Generator
    {
        // refresh(): recarga los defaults DB (p. ej. status 'prospect') que el modelo
        // en memoria no refleja tras el insert -> la respuesta 201 los incluye.
        return Generator::create($data)->refresh();
    }

    /**
     * Actualiza un Generador del operador ACTIVO (resuelto + scopeado por uuid).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(string $uuid, array $data): Generator
    {
        $generator = $this->findForActiveOperator($uuid);
        $generator->update($data);

        return $generator->refresh();
    }
}
