<?php

namespace App\Services\Generators;

use App\Models\Generator;
use App\Models\GeneratorSucursal;
use Illuminate\Database\Eloquent\Collection;

/**
 * Capa de dominio de las Sucursales (parte del agregado Generator). CRUD bajo un
 * generador del operador activo. El scoping por operador lo provee el global scope de
 * BelongsToOperator (operador bindeado por resolve.operator); el operator_id de la
 * sucursal se HEREDA del generador padre (tenantParentRelation, ADR-0016).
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

    /**
     * Crea una sucursal bajo un generador del operador ACTIVO. Resolver el generador
     * por uuid (global scope) → 404 si es de otro operador. operator_id NO se pasa: lo
     * hereda del generador (tenantParentRelation, ADR-0016).
     *
     * @param  array<string, mixed>  $data
     */
    public function createForGenerator(string $generatorUuid, array $data): GeneratorSucursal
    {
        $generator = Generator::where('uuid', $generatorUuid)->firstOrFail();
        $data['generator_id'] = $generator->id;

        $sucursal = GeneratorSucursal::create($data);

        return $this->findForActiveOperator($sucursal->uuid);
    }

    /**
     * Actualiza una sucursal del operador ACTIVO (resuelta + scopeada por uuid).
     *
     * @param  array<string, mixed>  $data
     */
    public function update(string $uuid, array $data): GeneratorSucursal
    {
        $sucursal = GeneratorSucursal::where('uuid', $uuid)->firstOrFail();
        $sucursal->update($data);

        return $this->findForActiveOperator($uuid);
    }

    /**
     * Baja lógica de una sucursal del operador ACTIVO (SoftDeletes, REGLA-031).
     */
    public function delete(string $uuid): void
    {
        GeneratorSucursal::where('uuid', $uuid)->firstOrFail()->delete();
    }
}
