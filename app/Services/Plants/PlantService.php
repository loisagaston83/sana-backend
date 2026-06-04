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

    /**
     * Planta del operador ACTIVO por uuid. El global scope acota al operador
     * bindeado -> uuid de otro operador NO matchea y firstOrFail lanza 404.
     */
    public function findForActiveOperator(string $uuid): Plant
    {
        return Plant::where('uuid', $uuid)->firstOrFail();
    }

    /**
     * Crea una Planta en el operador ACTIVO. operator_id lo setea BelongsToOperator.
     * refresh() recarga los defaults DB (p. ej. active true).
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Plant
    {
        return Plant::create($data)->refresh();
    }

    /**
     * Actualiza una Planta del operador ACTIVO (resuelta + scopeada por uuid).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(string $uuid, array $data): Plant
    {
        $plant = $this->findForActiveOperator($uuid);
        $plant->update($data);

        return $plant->refresh();
    }
}
