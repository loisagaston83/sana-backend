<?php

namespace App\Services\Drivers;

use App\Models\Driver;
use App\Models\User;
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
        return Driver::with('user')->orderBy('last_name')->get();
    }

    /**
     * Chofer del operador ACTIVO por uuid. El global scope acota al operador
     * bindeado -> uuid de otro operador NO matchea y firstOrFail lanza 404.
     */
    public function findForActiveOperator(string $uuid): Driver
    {
        return Driver::where('uuid', $uuid)->firstOrFail();
    }

    /**
     * Crea un Chofer en el operador ACTIVO. Mapea user_uuid -> user_id (la persona,
     * identidad global; el vinculo lo valido el StoreDriverRequest). operator_id lo
     * setea BelongsToOperator. refresh() recarga los defaults DB (status 'active').
     *
     * @param  array<string, mixed>  $data
     */
    public function create(array $data): Driver
    {
        $user = User::where('uuid', $data['user_uuid'])->firstOrFail();
        unset($data['user_uuid']);
        $data['user_id'] = $user->id;

        return Driver::create($data)->refresh();
    }

    /**
     * Actualiza un Chofer del operador ACTIVO (resuelto + scopeado por uuid). user_id
     * NO se toca (la persona del legajo es inmutable, ver UpdateDriverRequest).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(string $uuid, array $data): Driver
    {
        $driver = $this->findForActiveOperator($uuid);
        $driver->update($data);

        return $driver->refresh();
    }
}
