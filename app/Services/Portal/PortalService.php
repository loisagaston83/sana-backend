<?php

namespace App\Services\Portal;

use App\Models\Pickup;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;

/**
 * PortalService (SANA-9) — datos del portal del Generador (cliente). Read-only.
 *
 * Doble scoping: el global scope de BelongsToOperator aísla por operador activo, y acá
 * además se filtra por los Generators que el usuario logueado representa (pivote
 * generator_user). Así un Generador ve SOLO sus troqueles, no los de otros clientes del
 * mismo operador.
 */
class PortalService
{
    /**
     * Recolecciones completadas (troqueles) de los generadores del usuario, recientes primero.
     *
     * @return Collection<int, Pickup>
     */
    public function troquelesForUser(User $user): Collection
    {
        $generatorIds = $this->generatorIds($user);

        if ($generatorIds->isEmpty()) {
            return new Collection;
        }

        return Pickup::where('status', Pickup::STATUS_COMPLETED)
            ->whereHas('sucursal', fn ($q) => $q->whereIn('generator_id', $generatorIds))
            ->with(['sucursal.generator', 'items'])
            ->latest('completed_at')
            ->get();
    }

    /**
     * Resuelve un Pickup del usuario por uuid para descargar su troquel. Verifica que
     * pertenezca a un generador del usuario (no alcanza el scope de operador: dentro del
     * mismo operador hay otros clientes). Lanza 404 (firstOrFail / abort) si no aplica.
     */
    public function findTroquelPickupForUser(User $user, string $uuid): Pickup
    {
        $pickup = Pickup::where('uuid', $uuid)->with('sucursal')->firstOrFail();

        $generatorIds = $this->generatorIds($user);
        abort_unless($generatorIds->contains($pickup->sucursal?->generator_id), 404);

        return $pickup;
    }

    /**
     * Ids de los generadores que el usuario representa, en el operador activo (el global
     * scope de Generator filtra por operador).
     *
     * @return \Illuminate\Support\Collection<int, int>
     */
    private function generatorIds(User $user): \Illuminate\Support\Collection
    {
        return $user->generators()->pluck('generators.id');
    }
}
