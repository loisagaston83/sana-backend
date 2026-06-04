<?php

namespace App\Services\Generators;

use App\Models\Generator;
use App\Models\GeneratorSucursal;
use Illuminate\Database\Eloquent\Collection;

/**
 * Capa de dominio de las Sucursales (parte del agregado Generator). Lectura: listado
 * anidado bajo un generador del operador activo y detalle por uuid. El scoping por
 * operador lo provee el global scope de BelongsToOperator (operador bindeado por
 * resolve.operator); no se filtra a mano ni se recibe el operador por parámetro.
 */
class SucursalService
{
    /**
     * Sucursales de un generador del operador ACTIVO, ordenadas por alias. Resolver el
     * generador por uuid primero acota por operador (global scope) → un generador de
     * otro operador NO matchea y firstOrFail lanza 404.
     *
     * @return Collection<int, GeneratorSucursal>
     */
    public function listForGenerator(string $generatorUuid): Collection
    {
        $generator = Generator::where('uuid', $generatorUuid)->firstOrFail();

        return GeneratorSucursal::where('generator_id', $generator->id)
            ->withCount('responsibles')
            ->orderBy('alias')
            ->get();
    }

    /**
     * Sucursal del operador ACTIVO por uuid. 404 si no existe o es de otro operador.
     */
    public function findForActiveOperator(string $uuid): GeneratorSucursal
    {
        return GeneratorSucursal::where('uuid', $uuid)
            ->with('generator')
            ->withCount('responsibles')
            ->firstOrFail();
    }
}
